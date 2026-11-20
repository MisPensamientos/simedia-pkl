<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_targets', function (Blueprint $table): void {
            $table->json('rendered_video_urls')->nullable()->after('rendered_media_urls');
            $table->json('rendered_video_fingerprints')->nullable()->after('rendered_video_urls');
        });
    }

    public function down(): void
    {
        Schema::table('content_targets', function (Blueprint $table): void {
            $table->dropColumn(['rendered_video_urls', 'rendered_video_fingerprints']);
        });
    }
};
