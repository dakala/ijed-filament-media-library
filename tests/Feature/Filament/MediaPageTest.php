<?php

namespace Ijed\FilamentMediaLibrary\Tests\Feature\Filament;

use Filament\Actions\Testing\TestAction;
use Ijed\FilamentMediaLibrary\Filament\Forms\AssetPicker;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Pages\EditAsset;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Pages\ListAssets;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Support\AssetUploader;
use Ijed\FilamentMediaLibrary\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/** The library's own admin pages: /admin/media and the picker. */
class MediaPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
    }

    public function test_the_media_page_lists_files_as_a_grid_or_a_table(): void
    {
        $asset = $this->storeAsset('team.jpg');

        Livewire::test(ListAssets::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$asset]);

        Livewire::withQueryParams(['view' => 'table'])
            ->test(ListAssets::class)
            ->assertOk()
            ->assertSee('Used in')
            ->assertCanSeeTableRecords([$asset]);
    }

    public function test_grid_tiles_are_filled_around_the_focal_point_or_shown_whole(): void
    {
        $asset = $this->storeAsset('team.jpg');
        $asset->update(['focal_x' => 20.0, 'focal_y' => 75.0]);

        Livewire::test(ListAssets::class)
            ->assertSee('object-cover', false)
            ->assertSee('object-position: 20% 75%', false)
            ->assertSee('1200 × 800')
            ->assertSee('Landscape')
            ->assertActionVisible('containFit');

        Livewire::withQueryParams(['fit' => 'contain'])
            ->test(ListAssets::class)
            ->assertSet('fit', 'contain')
            ->assertSee('object-contain', false)
            ->assertDontSee('object-position: 20% 75%', false);

        Livewire::withQueryParams(['fit' => 'bogus', 'view' => 'table'])
            ->test(ListAssets::class)
            ->assertSet('fit', 'cover')
            ->assertActionHidden('containFit');
    }

    public function test_the_focal_point_is_picked_on_the_original_image_not_the_small_preview(): void
    {
        $asset = $this->storeAsset('christmas.jpg');

        Livewire::test(EditAsset::class, ['record' => $asset->getRouteKey()])
            ->assertSee('Focal point')
            ->assertSee($asset->url(), false)
            ->assertDontSee($asset->previewUrl(), false);
    }

    public function test_files_can_be_filtered_by_orientation(): void
    {
        $landscape = $this->storeAsset('wide.jpg');
        $portrait = app(AssetUploader::class)->store(UploadedFile::fake()->image('tall.jpg', 600, 900));
        $square = app(AssetUploader::class)->store(UploadedFile::fake()->image('square.jpg', 800, 780));
        $document = app(AssetUploader::class)->store(UploadedFile::fake()->create('minutes.pdf', 20, 'application/pdf'));

        $this->assertSame(['landscape', 'portrait', 'square', null], [$landscape->orientation(), $portrait->orientation(), $square->orientation(), $document->orientation()]);

        foreach (['landscape' => $landscape, 'portrait' => $portrait, 'square' => $square] as $orientation => $asset) {
            Livewire::test(ListAssets::class)
                ->filterTable('orientation', $orientation)
                ->assertCanSeeTableRecords([$asset])
                ->assertCanNotSeeTableRecords(collect([$landscape, $portrait, $square, $document])->reject(fn (Asset $other) => $other->is($asset))->all());
        }
    }

    public function test_files_uploaded_on_the_media_page_join_the_library_with_their_tags(): void
    {
        Livewire::test(ListAssets::class)
            ->callAction('upload', data: [
                'files' => [
                    UploadedFile::fake()->image('first.jpg', 800, 600),
                    UploadedFile::fake()->create('minutes.pdf', 20, 'application/pdf'),
                ],
                'tags' => ['Presentation night'],
            ])
            ->assertHasNoActionErrors();

        $this->assertEqualsCanonicalizing(['image', 'document'], Asset::query()->pluck('type')->map->value->all());
        $this->assertSame([['Presentation night'], ['Presentation night']], Asset::query()->pluck('tags')->all());
    }

    public function test_editing_an_asset_updates_its_details_and_a_replacement_shows_everywhere(): void
    {
        $asset = $this->storeAsset('old.jpg');
        $article = $this->article(['title' => 'Season review']);
        $article->attachLibraryAsset($asset, 'featured_image');

        Livewire::test(EditAsset::class, ['record' => $asset->getRouteKey()])
            ->assertSee('Used in')
            ->assertSee('Season review')
            ->fillForm([
                'name' => 'Under 9s team photo',
                'alt' => 'The under 9s squad in red kits',
                'replacement' => UploadedFile::fake()->image('new.jpg', 640, 480),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $asset->refresh();
        $this->assertSame('Under 9s team photo', $asset->name);
        $this->assertSame('The under 9s squad in red kits', $asset->alt);
        $this->assertSame(640, $asset->width);

        $media = $article->fresh()->getFirstMedia('featured_image');
        $this->assertSame('new.jpg', $media->file_name);
        $this->assertTrue($media->hasGeneratedConversion('thumb'));
    }

    public function test_the_focal_point_is_set_on_the_edit_page(): void
    {
        $asset = app(AssetUploader::class)->store($this->wideImagePath());
        $article = $this->article();
        $article->attachLibraryAsset($asset, 'featured_image');

        Livewire::test(EditAsset::class, ['record' => $asset->getRouteKey()])
            ->assertSee('Focal point')
            ->fillForm(['focal_x' => 4.5, 'focal_y' => 50])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(4.5, $asset->fresh()->focal_x);
        $this->assertSame('red', $this->colourOfThumb($article));
    }

    public function test_the_picker_lists_assets_of_the_fields_types_and_finds_them(): void
    {
        $image = $this->storeAsset('photo.jpg', ['tags' => ['Training']]);
        $document = app(AssetUploader::class)->store(UploadedFile::fake()->create('rules.pdf', 10, 'application/pdf'));

        $all = AssetPicker::make('assets')->getLibraryPage();
        $this->assertEqualsCanonicalizing([$image->id, $document->id], array_column($all['items'], 'id'));

        $images = AssetPicker::make('assets')->types(['image'])->getLibraryPage();
        $this->assertSame([$image->id], array_column($images['items'], 'id'));
        $this->assertNotNull($images['items'][0]['preview']);

        $this->assertSame([$document->id], array_column(AssetPicker::make('assets')->getLibraryPage(search: 'rules')['items'], 'id'));
        $this->assertSame([$image->id], array_column(AssetPicker::make('assets')->getLibraryPage(tag: 'Training')['items'], 'id'));
    }

    public function test_tags_are_tidied_filtered_and_edited_in_bulk(): void
    {
        $cup = $this->storeAsset('cup.jpg', ['tags' => [' Cup final ', 'U9s', 'u9s', '']]);
        $training = $this->storeAsset('training.jpg', ['tags' => ['Training']]);

        $this->assertSame(['Cup final', 'U9s'], $cup->fresh()->tags);
        $this->assertSame(['Cup final' => 'Cup final', 'Training' => 'Training', 'U9s' => 'U9s'], Asset::tagOptions());
        $this->assertSame([$cup->id], Asset::query()->search('cup fin')->pluck('id')->all(), 'Search matches tags');

        Livewire::test(ListAssets::class)
            ->filterTable('tag', 'Cup final')
            ->assertCanSeeTableRecords([$cup])
            ->assertCanNotSeeTableRecords([$training]);

        Livewire::test(ListAssets::class)
            ->selectTableRecords([$cup->id, $training->id])
            ->callAction(TestAction::make('addTags')->table()->bulk(), data: ['tags' => ['Season 2026/27']])
            ->assertHasNoActionErrors();

        $this->assertSame(['Season 2026/27', 'Training'], $training->fresh()->tags);

        Livewire::test(ListAssets::class)
            ->selectTableRecords([$cup->id, $training->id])
            ->callAction(TestAction::make('removeTags')->table()->bulk(), data: ['tags' => ['season 2026/27']])
            ->assertHasNoActionErrors();

        $this->assertSame(['Training'], $training->fresh()->tags);
    }
}
