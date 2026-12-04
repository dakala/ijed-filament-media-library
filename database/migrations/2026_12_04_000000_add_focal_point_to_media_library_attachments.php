<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('filament-media-library.table_names.attachments', 'media_library_attachments'), function (Blueprint $table): void {
            // This use's own crop: percent of width and height; null follows the asset.
            $table->decimal('focal_x', 5, 2)->nullable()->after('order_column');
            $table->decimal('focal_y', 5, 2)->nullable()->after('focal_x');
        });

        Schema::table(config('filament-media-library.table_names.assets', 'media_library_assets'), function (Blueprint $table): void {
            // The per-use crops its attachments ask for ({consumer, x, y}), so
            // conversions can be registered without a query.
            $table->json('crop_variants')->nullable()->after('consumers');
        });
    }

    public function down(): void
    {
        Schema::table(config('filament-media-library.table_names.attachments', 'media_library_attachments'), function (Blueprint $table): void {
            $table->dropColumn(['focal_x', 'focal_y']);
        });

        Schema::table(config('filament-media-library.table_names.assets', 'media_library_assets'), function (Blueprint $table): void {
            $table->dropColumn('crop_variants');
        });
    }
};
