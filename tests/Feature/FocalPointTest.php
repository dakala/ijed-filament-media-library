<?php

namespace Ijed\FilamentMediaLibrary\Tests\Feature;

use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Models\Attachment;
use Ijed\FilamentMediaLibrary\Support\AssetUploader;
use Ijed\FilamentMediaLibrary\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use Workbench\App\Models\Article;

class FocalPointTest extends TestCase
{
    public function test_cropped_sizes_keep_the_assets_focal_point_in_view(): void
    {
        [$asset, $article] = $this->wideImageOnAnArticle();
        $this->assertSame('mixed', $this->colourOfThumb($article), 'Centred by default');

        $asset->update(['focal_x' => 5, 'focal_y' => 50]);
        $this->assertSame('red', $this->colourOfThumb($article));

        $asset->update(['focal_x' => 95, 'focal_y' => 50]);
        $this->assertSame('blue', $this->colourOfThumb($article));
    }

    public function test_cropped_urls_change_when_the_assets_focal_point_moves(): void
    {
        [$asset, $article] = $this->wideImageOnAnArticle();
        $this->assertStringNotContainsString('?', $this->thumbUrl($article), 'Centred crops have no version');

        $asset->update(['focal_x' => 5, 'focal_y' => 50]);
        $this->assertStringEndsWith('?focus=5-50', $this->thumbUrl($article));

        $asset->update(['focal_x' => 95, 'focal_y' => 50]);
        $this->assertStringEndsWith('?focus=95-50', $this->thumbUrl($article));

        // Sizes that do not crop, and the original, are not versioned.
        $this->assertStringNotContainsString('focus=', $article->fresh()->getFirstMediaUrl('featured_image', 'large'));
        $this->assertStringNotContainsString('focus=', $article->fresh()->getFirstMediaUrl('featured_image'));
    }

    public function test_one_use_can_crop_around_its_own_point_without_changing_the_others(): void
    {
        [$asset, $hero] = $this->wideImageOnAnArticle();
        $other = $this->articleUsing($asset);
        $otherThumb = $this->thumbUrl($other);

        $this->attachmentOf($hero)->setFocalPoint(5, 50);

        $this->assertSame('red', $this->colourOfThumb($hero));
        $this->assertSame('mixed', $this->colourOfThumb($other), 'Other uses keep the asset\'s crop');
        $this->assertSame($otherThumb, $this->thumbUrl($other));
        $this->assertMatchesRegularExpression('/-lib-[0-9a-f]{10}-f5-50\./', $this->thumbUrl($hero));
        $this->assertSame([['consumer' => Article::class.'@featured_image', 'x' => 5, 'y' => 50]], $asset->fresh()->crop_variants);

        // The asset's focal point no longer moves this use's crop.
        $asset->fresh()->update(['focal_x' => 95, 'focal_y' => 50]);
        $this->assertSame('red', $this->colourOfThumb($hero));
        $this->assertSame('blue', $this->colourOfThumb($other));
    }

    public function test_moving_or_clearing_a_uses_point_removes_crops_nothing_uses(): void
    {
        [$asset, $article] = $this->wideImageOnAnArticle();

        $this->attachmentOf($article)->setFocalPoint(5, 50);
        $first = $this->thumbPath($article);
        Storage::disk('public')->assertExists($first);

        $this->attachmentOf($article)->setFocalPoint(95, 50);
        $this->assertSame('blue', $this->colourOfThumb($article));
        Storage::disk('public')->assertMissing($first);

        $second = $this->thumbPath($article);
        $this->attachmentOf($article)->setFocalPoint(null, null);
        Storage::disk('public')->assertMissing($second);
        $this->assertNull($asset->fresh()->crop_variants);
        $this->assertSame('mixed', $this->colourOfThumb($article));
    }

    public function test_a_crop_two_uses_share_is_kept_until_neither_needs_it(): void
    {
        [$asset, $first] = $this->wideImageOnAnArticle();
        $second = $this->articleUsing($asset);

        $this->attachmentOf($first)->setFocalPoint(5, 50);
        $this->attachmentOf($second)->setFocalPoint(5.2, 49.8);
        $path = $this->thumbPath($first);
        $this->assertSame($path, $this->thumbPath($second), 'Same whole-percent point, same file');

        $first->detachLibraryAsset($asset, 'featured_image');
        Storage::disk('public')->assertExists($path);

        $second->forceDelete();
        Storage::disk('public')->assertMissing($path);
        $this->assertNull($asset->fresh()->crop_variants);
    }

    /** @return array{0: Asset, 1: Article} */
    private function wideImageOnAnArticle(): array
    {
        $asset = app(AssetUploader::class)->store($this->wideImagePath());

        return [$asset, $this->articleUsing($asset)];
    }

    private function articleUsing(Asset $asset): Article
    {
        $article = $this->article();
        $article->attachLibraryAsset($asset, 'featured_image');

        return $article;
    }

    private function attachmentOf(Article $article): Attachment
    {
        return $article->fresh()->getFirstMedia('featured_image')->attachment();
    }

    private function thumbUrl(Article $article): string
    {
        return $article->fresh()->getFirstMediaUrl('featured_image', 'thumb');
    }

    private function thumbPath(Article $article): string
    {
        return $article->fresh()->getFirstMedia('featured_image')->getPathRelativeToRoot('thumb');
    }
}
