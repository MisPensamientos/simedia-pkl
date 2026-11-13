<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->json('slide_media_types')->nullable();
            $table->json('slide_clips')->nullable();
            $table->json('slide_audio')->nullable();
            $table->json('slide_covers')->nullable();
            $table->json('slide_template_overlays')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->dropColumn([
                'slide_media_types', 'slide_clips', 'slide_audio', 'slide_covers', 'slide_template_overlays',
            ]);
        });
    }
};
