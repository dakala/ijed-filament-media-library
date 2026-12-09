<?php

namespace Ijed\FilamentMediaLibrary\Tests\Feature;

use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;
use Workbench\App\Models\Article;
use Workbench\App\Models\LegacyArticle;

class AdoptMediaTest extends TestCase
{
    public function test_existing_media_is_adopted_with_its_conversions_and_duplicates_are_merged(): void
    {
        $bytes = $this->imageBytes();
        $first = $this->articleWithOwnedMedia($bytes);
        $second = $this->articleWithOwnedMedia($bytes);
        $legacy = Media::query()->where('model_type', Article::class)->orderBy('id')->get();
        $legacyThumb = $legacy[0]->getPathRelativeToRoot('thumb');
        Storage::disk('public')->assertExists($legacyThumb);
        $originalUrl = $legacy[0]->getUrl();

        $this->artisan('filament-media-library:adopt')->assertSuccessful();

        $asset = Asset::query()->sole();
        $this->assertSame($legacy[0]->id, $asset->file()->id, 'The first media row is re-owned, not copied');
        $this->assertSame(1, Media::query()->count(), 'The identical second file was merged');

        foreach ([$first, $second] as $article) {
            $media = $article->fresh()->getFirstMedia('featured_image');
            $this->assertSame($originalUrl, $media->getUrl());
            $this->assertTrue($media->hasGeneratedConversion('thumb'));
            Storage::disk('public')->assertExists($media->getPathRelativeToRoot('thumb'));
        }

        Storage::disk('public')->assertMissing($legacyThumb);

        Artisan::call('filament-media-library:adopt');
        $this->assertSame(1, Asset::query()->count(), 'Re-running is a no-op');
    }

    public function test_a_dry_run_reports_without_adopting(): void
    {
        $this->articleWithOwnedMedia($this->imageBytes());

        $this->artisan('filament-media-library:adopt', ['--dry-run' => true])
            ->expectsOutputToContain(Article::class.' [featured_image, gallery]: 1')
            ->assertSuccessful();

        $this->assertSame(0, Asset::query()->count());
    }

    public function test_without_deduplication_identical_files_stay_separate_assets(): void
    {
        $bytes = $this->imageBytes();
        $this->articleWithOwnedMedia($bytes);
        $this->articleWithOwnedMedia($bytes);

        $this->artisan('filament-media-library:adopt', ['--no-dedupe' => true])->assertSuccessful();

        $this->assertSame(2, Asset::query()->count());
    }

    public function test_library_collections_still_show_media_the_model_owns_until_it_is_adopted(): void
    {
        $article = $this->articleWithOwnedMedia($this->imageBytes());

        $this->assertTrue($article->hasMedia('featured_image'));
        $this->assertNotSame('', $article->getFirstMediaUrl('featured_image', 'thumb'));
    }

    public function test_machine_generated_file_names_are_replaced_by_the_owners_title(): void
    {
        $article = $this->article(['title' => 'Under 9s win the cup']);
        $article->addMedia($this->image('5f2b8c9d0e1a4b3c2d1e0f9a8b7c6d5e.jpg'))->toMediaCollection('featured_image');
        $article->addMedia($this->image('Cup final huddle.jpg', 900))->toMediaCollection('gallery');

        $this->assertEqualsCanonicalizing(['Under 9s win the cup', 'Cup final huddle'], Asset::query()->pluck('name')->all());
    }

    public function test_files_move_when_the_path_generator_puts_the_library_elsewhere(): void
    {
        config(['media-library.path_generator' => ByOwnerPathGenerator::class]);
        $disk = Storage::disk('public');

        // Existing media, adopted by the command.
        $owned = $this->articleWithOwnedMedia($this->imageBytes());
        $legacy = Media::query()->where('model_type', Article::class)->sole();
        $disk->assertExists("owned/{$legacy->id}/photo.jpg");

        $this->artisan('filament-media-library:adopt')->assertSuccessful();

        $media = $owned->fresh()->getFirstMedia('featured_image');
        $disk->assertExists("library/{$legacy->id}/photo.jpg");
        $this->assertStringStartsWith("library/{$legacy->id}/conversions/", $media->getPathRelativeToRoot('thumb'));
        $disk->assertExists($media->getPathRelativeToRoot('thumb'));
        $disk->assertMissing("owned/{$legacy->id}/photo.jpg");
        $this->assertSame([], $disk->files("owned/{$legacy->id}/conversions"));

        // New media, adopted as it is added.
        $article = $this->article();
        $added = $article->addMedia($this->image('new.jpg', 900))->toMediaCollection('featured_image');

        $disk->assertExists("library/{$added->id}/new.jpg");
        $disk->assertExists($article->fresh()->getFirstMedia('featured_image')->getPathRelativeToRoot('thumb'));
        $disk->assertMissing("owned/{$added->id}/new.jpg");
    }

    private function imageBytes(): string
    {
        $image = $this->image();

        return file_get_contents($image->getRealPath());
    }

    /** Media stored the way Article did before it used the library. */
    private function articleWithOwnedMedia(string $bytes): Article
    {
        $legacy = LegacyArticle::query()->create(['title' => 'Old report']);
        $media = $legacy->addMediaFromString($bytes)->usingFileName('photo.jpg')->toMediaCollection('featured_image');
        $media->forceFill(['model_type' => Article::class])->saveQuietly();

        return Article::query()->findOrFail($legacy->id);
    }
}

/** Puts library files and files models own in different directories. */
class ByOwnerPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        return (is_a($media->model_type, Asset::class, true) ? 'library' : 'owned').'/'.$media->getKey().'/';
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->getPath($media).'conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->getPath($media).'responsive-images/';
    }
}
