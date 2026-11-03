<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The text of a post, versioned so an AI draft never overwrites what the operator wrote.
 *
 * Every optional element is nullable rather than defaulted to an empty array: `absent` and `empty`
 * mean different things in the contract, and the resource only emits a key when it has a value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('source');
            $table->text('headline');
            $table->text('caption');
            $table->json('hashtags');
            $table->text('supporting_text')->nullable();
            $table->string('cover_category', 24)->nullable();
            $table->string('cover_handle', 30)->nullable();
            $table->json('slide_headlines')->nullable();
            $table->json('slide_bodies')->nullable();
            $table->json('slide_media_urls')->nullable();
            $table->json('slide_framings')->nullable();
            $table->boolean('user_edited')->default(false);
            $table->timestamps();

            $table->index(['content_id', 'created_at']);
        });

        Schema::table('contents', function (Blueprint $table): void {
            $table->foreign('selected_version_id')
                ->references('id')
                ->on('content_versions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contents', function (Blueprint $table): void {
            $table->dropForeign(['selected_version_id']);
        });

        Schema::dropIfExists('content_versions');
    }
};
