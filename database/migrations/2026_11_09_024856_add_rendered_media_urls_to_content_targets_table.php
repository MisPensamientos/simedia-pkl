<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The slides as the template drew them, ready for Instagram.
 *
 * `media_urls` holds the operator's own photographs: they are the edit surface. Instagram receives
 * what a follower sees, so the publisher reads this column first and falls back to the photographs
 * for rows saved before anyone rendered a canvas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_targets', function (Blueprint $table): void {
            $table->json('rendered_media_urls')->nullable()->after('media_urls');
        });
    }

    public function down(): void
    {
        Schema::table('content_targets', function (Blueprint $table): void {
            $table->dropColumn('rendered_media_urls');
        });
    }
};
