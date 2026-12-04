<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The tenant column TeamAsset needs; runs after the package's migrations.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_library_assets', function (Blueprint $table): void {
            $table->unsignedBigInteger('team_id')->nullable()->index();
        });
    }
};
