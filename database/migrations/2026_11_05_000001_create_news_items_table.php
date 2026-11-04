<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Articles the Create flow can start a draft from.
 *
 * `narvia-v1` has no news table: its frontend scrapes Kompas, Detik, Kumparan and Narasi TV into a
 * committed JSON fixture. This port keeps the same normalised shape but stores it in the database, so
 * the operator's page reads it as props instead of a bundled file.
 *
 * `url` is the identity: the scraper upserts on it, which is what stops the same article appearing
 * twice after a refresh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_items', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 20);
            $table->string('location_id', 50)->nullable();
            $table->string('source', 50);
            $table->string('title', 200);
            $table->string('summary', 280);
            $table->text('image_url')->nullable();
            $table->string('url', 2048)->unique();
            $table->dateTime('published_at');
            $table->string('category', 50)->nullable();
            $table->boolean('is_breaking')->default(false);
            $table->timestamps();

            $table->index(['scope', 'published_at']);
            $table->index('location_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_items');
    }
};
