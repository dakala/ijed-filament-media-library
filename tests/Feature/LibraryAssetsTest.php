<?php

namespace Ijed\FilamentMediaLibrary\Tests\Feature;

use Ijed\FilamentMediaLibrary\Conversions\ConversionRegistry;
use Ijed\FilamentMediaLibrary\Media\AttachedMedia;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Support\AssetType;
use Ijed\FilamentMediaLibrary\Support\AssetUploader;
use Ijed\FilamentMediaLibrary\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Workbench\App\Models\Article;
use Workbench\App\Models\Banner;

class LibraryAssetsTest extends TestCase
{
    public function test_media_added_to_a_library_collection_becomes_a_shared_asset(): void
    {
        $article = $this->article();

        $article->addMedia($this->image())->toMediaCollection('featured_image');

        $asset = Asset::query()->sole();
        $this->assertSame(AssetType::Image, $asset->type);
        $this->assertSame(1200, $asset->width);
        $this->assertNotNull($asset->checksum);
        $this->assertSame(0, Media::query()->where('model_type', Article::class)->count(), 'The article owns no media');

        $media = $article->fresh()->getFirstMedia('featured_image');
        $this->assertInstanceOf(AttachedMedia::class, $media);
        $this->assertTrue($media->hasGeneratedConversion('thumb'));
        $this->assertStringContainsString('-lib-', $article->fresh()->getFirstMediaUrl('featured_image', 'thumb'));
        Storage::disk('public')->assertExists($media->getPathRelativeToRoot('thumb'));
    }

    public function test_adding_a_file_already_in_the_library_reuses_its_asset(): void
    {
        $image = $this->image();
        $bytes = file_get_contents($image->getRealPath());
        $first = $this->article();
        $second = $this->article();
        $third = $this->article();

        $first->addMediaFromString($bytes)->usingFileName('logo.jpg')->toMediaCollection('featured_image');
        $added = $second->addMediaFromString($bytes)->usingFileName('logo-copy.jpg')->toMediaCollection('gallery');
        $third->addMedia($this->image('other.jpg', 800))->toMediaCollection('featured_image');

        $this->assertSame(2, Asset::query()->count());
        $this->assertSame(2, Media::query()->count(), 'The identical copy is not kept');

        $shared = $first->fresh()->getFirstMedia('featured_image');
        $this->assertSame($shared->id, $second->fresh()->getFirstMedia('gallery')->id);
        $this->assertSame($shared->id, $added->id, 'The caller gets the file it now uses');
        $this->assertNotSame($shared->id, $third->fresh()->getFirstMedia('featured_image')->id);
        $this->assertSame([], preg_grep('/logo-copy/', Storage::disk('public')->allFiles()), 'The copy\'s files are gone');

        foreach ([[$first, 'featured_image'], [$second, 'gallery']] as [$article, $collection]) {
            $media = $article->fresh()->getFirstMedia($collection);
            Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
            Storage::disk('public')->assertExists($media->getPathRelativeToRoot('thumb'));
        }
    }

    public function test_without_deduplication_an_identical_file_becomes_its_own_asset(): void
    {
        config(['filament-media-library.deduplicate_uploads' => false]);
        $image = $this->image();
        $bytes = file_get_contents($image->getRealPath());

        $this->article()->addMediaFromString($bytes)->usingFileName('a.jpg')->toMediaCollection('featured_image');
        $this->article()->addMediaFromString($bytes)->usingFileName('b.jpg')->toMediaCollection('featured_image');

        $this->assertSame(2, Asset::query()->count());
    }

    public function test_collections_outside_the_library_stay_owned_by_the_model(): void
    {
        $article = $this->article();

        $article->addMedia($this->image())->toMediaCollection('attachments');

        $this->assertSame(0, Asset::query()->count());
        $this->assertSame(1, Media::query()->where('model_type', Article::class)->count());
        $this->assertNotInstanceOf(AttachedMedia::class, $article->fresh()->getFirstMedia('attachments'));
    }

    public function test_one_asset_can_be_used_by_several_models_with_their_own_conversions(): void
    {
        $asset = app(AssetUploader::class)->store($this->image());
        $article = $this->article();
        $banner = Banner::query()->create(['name' => 'Home banner']);

        $article->attachLibraryAsset($asset, 'featured_image');
        $banner->attachLibraryAsset($asset, 'image');

        $articleMedia = $article->fresh()->getFirstMedia('featured_image');
        $bannerMedia = $banner->fresh()->getFirstMedia('image');

        $this->assertSame($articleMedia->id, $bannerMedia->id, 'Both use the same file');
        $this->assertNotSame($articleMedia->getUrl('thumb'), $bannerMedia->getUrl('thumb'));

        foreach ([[$articleMedia, 300, 300], [$bannerMedia, 320, 180]] as [$media, $width, $height]) {
            $this->assertTrue($media->hasGeneratedConversion('thumb'));
            [$actualWidth, $actualHeight] = getimagesize(Storage::disk('public')->path($media->getPathRelativeToRoot('thumb')));
            $this->assertSame([$width, $height], [$actualWidth, $actualHeight]);
        }

        $this->assertEqualsCanonicalizing(
            [ConversionRegistry::consumerKey(Article::class, 'featured_image'), ConversionRegistry::consumerKey(Banner::class, 'image')],
            $asset->fresh()->consumers,
        );
    }

    public function test_identical_definitions_share_one_conversion(): void
    {
        $registry = app(ConversionRegistry::class);
        $article = $registry->nameMap(Article::class.'@featured_image');
        $banner = $registry->nameMap(Banner::class.'@image');

        // Article's thumb and Banner's square are both 300x300 crops.
        $this->assertSame($article['thumb'], $banner['square']);
        $this->assertNotSame($article['thumb'], $banner['thumb']);
        $this->assertStringStartsWith('lib-', $article['thumb']);

        // Conversions limited to other collections are not mapped.
        $this->assertArrayNotHasKey('large', $registry->nameMap(Article::class.'@gallery'));
    }

    public function test_removing_media_from_a_model_detaches_without_deleting_the_file(): void
    {
        $asset = app(AssetUploader::class)->store($this->image());
        [$first, $second] = [$this->article(), $this->article()];
        $first->attachLibraryAsset($asset, 'featured_image');
        $second->attachLibraryAsset($asset, 'featured_image');

        $first->clearMediaCollection('featured_image');

        $this->assertFalse($first->fresh()->hasMedia('featured_image'));
        $this->assertTrue($second->fresh()->hasMedia('featured_image'));
        Storage::disk('public')->assertExists($asset->file()->getPathRelativeToRoot());
    }

    public function test_single_file_collections_replace_the_attachment_and_keep_the_old_asset(): void
    {
        $article = $this->article();
        $article->addMedia($this->image('first.jpg'))->toMediaCollection('featured_image');
        $article->addMedia($this->image('second.jpg', 800))->toMediaCollection('featured_image');

        $article->refresh();
        $this->assertCount(1, $article->getMedia('featured_image'));
        $this->assertSame('second', $article->getFirstMedia('featured_image')->name);
        $this->assertSame(2, Asset::query()->count());
    }

    public function test_multi_file_collections_keep_their_order(): void
    {
        $article = $this->article();
        $assets = collect(['one.jpg', 'two.jpg', 'three.jpg'])->map(fn (string $name) => $this->storeAsset($name));

        $article->syncLibraryAssets('gallery', [$assets[2]->id, $assets[0]->id, $assets[1]->id]);

        $this->assertSame(['three', 'one', 'two'], $article->fresh()->getMedia('gallery')->pluck('name')->all());

        $article->syncLibraryAssets('gallery', [$assets[1]->id]);
        $this->assertSame(['two'], $article->fresh()->getMedia('gallery')->pluck('name')->all());
    }

    public function test_force_deleting_a_model_removes_its_attachments_only(): void
    {
        $asset = app(AssetUploader::class)->store($this->image());
        $article = $this->article();
        $article->attachLibraryAsset($asset, 'featured_image');

        $article->delete();
        $this->assertSame(1, DB::table(MediaLibrary::attachmentsTable())->count(), 'Soft deletes keep attachments');

        $article->forceDelete();
        $this->assertSame(0, DB::table(MediaLibrary::attachmentsTable())->count());
        $this->assertNotNull($asset->fresh()->file());
    }

    public function test_eager_loading_reads_library_media_without_a_query_per_model(): void
    {
        $asset = app(AssetUploader::class)->store($this->image());
        foreach (range(1, 5) as $index) {
            $this->article(['title' => "Article {$index}"])->attachLibraryAsset($asset, 'featured_image');
        }

        $articles = Article::query()->withMediaLibrary()->get();

        DB::enableQueryLog();
        $articles->each(fn (Article $article) => $article->getFirstMediaUrl('featured_image', 'thumb'));
        $this->assertSame([], DB::getQueryLog());
    }
}
