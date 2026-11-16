<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One Instagram post judged for one keyword, with the drafts written from it.
 *
 * Unlike `instagram_posts`, these rows are not a cache: each verdict and each draft costs a paid
 * provider call, so a re-search updates the post's facts and leaves the verdict and both drafts
 * untouched. Both drafts exist side by side because the operator picks the stance, not the verdict.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sentiment_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('keyword', 60);
            $table->string('short_code', 64);
            $table->string('url', 255)->nullable();
            $table->string('owner_username', 120)->nullable();
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->string('type', 32);
            $table->unsignedTinyInteger('slide_count')->default(1);
            $table->json('image_urls')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('synced_at');
            $table->string('sentiment', 8);
            $table->string('sentiment_reason', 200);
            $table->dateTime('sentiment_at');
            $table->json('contra')->nullable();
            $table->dateTime('contra_written_at')->nullable();
            $table->json('pro')->nullable();
            $table->dateTime('pro_written_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'keyword', 'short_code']);
            $table->index(['user_id', 'keyword', 'likes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sentiment_posts');
    }
};
