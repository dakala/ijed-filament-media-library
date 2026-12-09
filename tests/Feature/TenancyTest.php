<?php

namespace Ijed\FilamentMediaLibrary\Tests\Feature;

use Ijed\FilamentMediaLibrary\Support\AssetUploader;
use Ijed\FilamentMediaLibrary\Tests\TestCase;
use InvalidArgumentException;
use Workbench\App\Models\Article;
use Workbench\App\Models\LegacyArticle;
use Workbench\App\Models\TeamAsset;

/** An app that scopes assets (here by team) through its own asset model. */
class TenancyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['filament-media-library.asset_model' => TeamAsset::class]);
    }

    public function test_assets_take_the_team_of_the_model_they_are_created_for(): void
    {
        $article = $this->article(['team_id' => 7]);

        $article->addMedia($this->image())->toMediaCollection('featured_image');

        $this->assertSame(7, TeamAsset::query()->sole()->team_id);
    }

    public function test_another_teams_asset_cannot_be_attached(): void
    {
        $foreign = app(AssetUploader::class)->store($this->image(), consumer: $this->article(['team_id' => 1]));
        $article = $this->article(['team_id' => 2]);

        $this->expectException(InvalidArgumentException::class);

        $article->attachLibraryAsset($foreign, 'featured_image');
    }

    public function test_a_new_identical_file_reuses_an_asset_only_within_its_team(): void
    {
        $image = $this->image();
        $bytes = file_get_contents($image->getRealPath());

        foreach ([1, 1, 2] as $team) {
            $this->article(['team_id' => $team])->addMediaFromString($bytes)->usingFileName('photo.jpg')->toMediaCollection('featured_image');
        }

        $this->assertEqualsCanonicalizing([1, 2], TeamAsset::query()->pluck('team_id')->all());
    }

    public function test_identical_files_are_only_merged_within_a_team(): void
    {
        $image = $this->image();
        $bytes = file_get_contents($image->getRealPath());

        foreach ([1, 1, 2] as $team) {
            $legacy = LegacyArticle::query()->create(['title' => 'Report', 'team_id' => $team]);
            $legacy->addMediaFromString($bytes)->usingFileName('photo.jpg')->toMediaCollection('featured_image')
                ->forceFill(['model_type' => Article::class])->saveQuietly();
        }

        $this->artisan('filament-media-library:adopt')->assertSuccessful();

        $this->assertEqualsCanonicalizing([1, 2], TeamAsset::query()->pluck('team_id')->all());
    }
}
