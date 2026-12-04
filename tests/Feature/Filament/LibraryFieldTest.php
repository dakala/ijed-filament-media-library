<?php

namespace Ijed\FilamentMediaLibrary\Tests\Feature\Filament;

use Filament\Actions\Testing\TestAction;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Support\AssetUploader;
use Ijed\FilamentMediaLibrary\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Workbench\App\Filament\Resources\Articles\Pages\EditArticle;
use Workbench\App\Filament\Resources\Articles\Pages\ListArticles;

/** MediaLibraryFileUpload and MediaLibraryImageColumn on an app's own resource. */
class LibraryFieldTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
    }

    public function test_a_file_chosen_from_the_library_is_used_without_leaving_the_form(): void
    {
        $asset = $this->storeAsset('team.jpg');
        $article = $this->article();

        Livewire::test(EditArticle::class, ['record' => $article->id])
            ->callAction(TestAction::make('chooseFromLibrary')->schemaComponent('featured_image'), data: ['assets' => [$asset->id]])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $media = $article->fresh()->getFirstMedia('featured_image');
        $this->assertSame($asset->file()->id, $media?->id);
        $this->assertTrue($media->hasGeneratedConversion('thumb'), 'The article\'s conversions are generated for the asset');
    }

    public function test_uploading_on_a_form_stores_the_file_in_the_library(): void
    {
        $article = $this->article();

        Livewire::test(EditArticle::class, ['record' => $article->id])
            ->set('data.featured_image', [UploadedFile::fake()->image('match.jpg', 1000, 600)])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(Asset::query()->sole()->file()->id, $article->fresh()->getFirstMedia('featured_image')?->id);
    }

    public function test_uploading_a_file_the_library_already_has_reuses_it(): void
    {
        // Fake images of the same size are identical files.
        $existing = app(AssetUploader::class)->store(UploadedFile::fake()->image('match.jpg', 1000, 600));
        $article = $this->article();

        Livewire::test(EditArticle::class, ['record' => $article->id])
            ->set('data.featured_image', [UploadedFile::fake()->image('match-again.jpg', 1000, 600)])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Asset::query()->count());
        $this->assertSame($existing->file()->id, $article->fresh()->getFirstMedia('featured_image')?->id);
    }

    public function test_the_crop_is_adjusted_for_this_record_only(): void
    {
        $asset = app(AssetUploader::class)->store($this->wideImagePath());
        $article = $this->article();
        $article->attachLibraryAsset($asset, 'featured_image');
        $key = 'a'.$article->fresh()->getFirstMedia('featured_image')->attachment()->id;

        Livewire::test(EditArticle::class, ['record' => $article->id])
            ->assertSee('Adjust crop')
            ->callAction(TestAction::make('adjustLibraryCrop')->schemaComponent('featured_image'), data: [
                'crops' => [$key => ['focal_x' => 4.5, 'focal_y' => 50]],
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(4.5, $article->fresh()->getFirstMedia('featured_image')->attachment()->focal_x);
        $this->assertNull($asset->fresh()->focal_x, 'The library focal point is unchanged');
        $this->assertSame('red', $this->colourOfThumb($article));
    }

    public function test_adjust_crop_is_hidden_until_the_record_uses_a_library_image(): void
    {
        Livewire::test(EditArticle::class, ['record' => $this->article()->id])
            ->assertSee('Choose from library')
            ->assertDontSee('Adjust crop');
    }

    public function test_the_table_column_shows_library_images(): void
    {
        $asset = $this->storeAsset('team.jpg');
        $article = $this->article();
        $article->attachLibraryAsset($asset, 'featured_image');

        // The article's thumb, under its library name (the URL itself depends
        // on the disk's visibility).
        $thumb = basename($article->fresh()->getFirstMedia('featured_image')->getPath('thumb'));
        $this->assertStringContainsString('-lib-', $thumb);

        Livewire::test(ListArticles::class)
            ->assertCanSeeTableRecords([$article])
            ->assertSee($thumb, false);
    }
}
