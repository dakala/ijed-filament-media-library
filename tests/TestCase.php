<?php

namespace Ijed\FilamentMediaLibrary\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\QueryBuilder\QueryBuilderServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Ijed\FilamentMediaLibrary\MediaLibraryServiceProvider;
use Ijed\FilamentMediaLibrary\Support\AssetUploader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Kirschbaum\PowerJoins\PowerJoinsServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider as SpatieMediaLibraryServiceProvider;
use Workbench\App\Models\Article;
use Workbench\App\Models\User;
use Workbench\App\Providers\AdminPanelProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    protected function getPackageProviders($app): array
    {
        return [
            ActionsServiceProvider::class,
            BladeCaptureDirectiveServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            LivewireServiceProvider::class,
            NotificationsServiceProvider::class,
            PowerJoinsServiceProvider::class,
            QueryBuilderServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            SpatieMediaLibraryServiceProvider::class,
            MediaLibraryServiceProvider::class,
            AdminPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('media-library.disk_name', 'public');
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../workbench/database/migrations');
    }

    /** Sign in to the admin panel. */
    protected function actingAsAdmin(): static
    {
        Filament::setCurrentPanel('admin');

        return $this->actingAs(User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'secret',
        ]));
    }

    protected function article(array $attributes = []): Article
    {
        return Article::query()->create(['title' => 'Cup final report', ...$attributes]);
    }

    protected function image(string $name = 'photo.jpg', int $width = 1200): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, (int) ($width * 2 / 3));
    }

    protected function storeAsset(string $name = 'photo.jpg', array $attributes = [])
    {
        return app(AssetUploader::class)->store(UploadedFile::fake()->image($name, 1200, 800), attributes: $attributes);
    }

    /** A 1200x400 PNG: red left third, white middle, blue right third. */
    protected function wideImagePath(): string
    {
        $image = imagecreatetruecolor(1200, 400);
        imagefilledrectangle($image, 0, 0, 399, 399, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 400, 0, 799, 399, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 800, 0, 1199, 399, imagecolorallocate($image, 0, 0, 255));
        $path = sys_get_temp_dir().'/wide-'.uniqid().'.png';
        imagepng($image, $path);

        return $path;
    }

    /** "red", "blue" or "mixed": the colour across a 300x300 thumb. */
    protected function colourOfThumb(Article $article, string $collection = 'featured_image'): string
    {
        $media = $article->fresh()->getFirstMedia($collection);
        $thumb = imagecreatefromstring(file_get_contents($media->getPath('thumb')));
        $sample = fn (int $x): array => array_values(imagecolorsforindex($thumb, imagecolorat($thumb, $x, 150)));

        [$left, $right] = [$sample(20), $sample(280)];
        $is = fn (array $rgb, string $colour): bool => $colour === 'red'
            ? $rgb[0] > 200 && $rgb[2] < 60
            : $rgb[2] > 200 && $rgb[0] < 60;

        return match (true) {
            $is($left, 'red') && $is($right, 'red') => 'red',
            $is($left, 'blue') && $is($right, 'blue') => 'blue',
            default => 'mixed',
        };
    }
}
