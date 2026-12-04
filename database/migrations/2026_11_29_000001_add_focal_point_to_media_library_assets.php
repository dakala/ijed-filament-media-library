<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('filament-media-library.table_names.assets', 'media_library_assets'), function (Blueprint $table): void {
            // Percent of width and height; null means the centre.
            $table->decimal('focal_x', 5, 2)->nullable()->after('height');
            $table->decimal('focal_y', 5, 2)->nullable()->after('focal_x');
        });
    }

    public function down(): void
    {
        Schema::table(config('filament-media-library.table_names.assets', 'media_library_assets'), function (Blueprint $table): void {
            $table->dropColumn(['focal_x', 'focal_y']);
        });
    }
};
