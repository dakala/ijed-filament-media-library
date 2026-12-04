<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $assets = config('filament-media-library.table_names.assets', 'media_library_assets');
        $attachments = config('filament-media-library.table_names.attachments', 'media_library_attachments');

        Schema::create($assets, function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('alt')->nullable();
            $table->text('caption')->nullable();
            $table->string('type', 16)->index();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('checksum', 64)->nullable()->index();
            // Consumer "type@collection" keys whose conversions this asset generates.
            $table->json('consumers')->nullable();
            $table->foreignId('uploaded_by')->nullable();
            $table->timestamps();
        });

        Schema::create($attachments, function (Blueprint $table) use ($assets): void {
            $table->id();
            $table->foreignId('asset_id')->constrained($assets)->cascadeOnDelete();
            $table->string('attachable_type');
            $table->unsignedBigInteger('attachable_id');
            $table->string('collection');
            $table->unsignedInteger('order_column')->default(0);
            $table->timestamps();

            $table->unique(['asset_id', 'attachable_type', 'attachable_id', 'collection'], 'media_library_attachment_unique');
            $table->index(['attachable_type', 'attachable_id', 'collection'], 'media_library_attachment_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('filament-media-library.table_names.attachments', 'media_library_attachments'));
        Schema::dropIfExists(config('filament-media-library.table_names.assets', 'media_library_assets'));
    }
};
