<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Instagram posts used as reference material in the Create picker.
 *
 * The table is a cache of what the scraper last saw for one province, not a source of truth: a
 * refresh replaces that province's rows, so nothing here outlives the run that wrote it. The
 * identity is the post within its province; the same short code can appear under two provinces and
 * both rows are wanted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('location', 100);
            $table->string('short_code', 64);
            $table->string('owner_username', 150)->nullable();
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->string('type', 32);
            $table->unsignedTinyInteger('slide_count')->default(1);
            $table->json('image_urls')->nullable();
            $table->dateTime('published_at');
            $table->dateTime('synced_at');
            $table->timestamps();

            $table->unique(['location', 'short_code']);
            $table->index(['location', 'likes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_posts');
    }
};
