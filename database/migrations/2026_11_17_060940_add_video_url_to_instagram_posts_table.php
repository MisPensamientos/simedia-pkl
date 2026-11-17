<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_posts', function (Blueprint $table): void {
            $table->string('video_url', 2048)->nullable()->after('image_urls');
        });
    }

    public function down(): void
    {
        Schema::table('instagram_posts', function (Blueprint $table): void {
            $table->dropColumn('video_url');
        });
    }
};
