<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per post the operator is composing.
 *
 * `narvia-v1` keys this table with ULIDs. The frontend types every content id as `number`, so the
 * port swaps in an auto-incrementing key rather than making TypeScript carry strings it never
 * expected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('content_type');
            $table->string('status')->default('Draft');
            $table->string('aspect')->default('4/5');
            $table->unsignedBigInteger('selected_version_id')->nullable();
            $table->text('media_url')->nullable();
            $table->string('news_source', 100)->nullable();
            $table->string('news_url', 2048)->nullable();
            $table->json('text_style')->nullable();
            $table->string('image_style')->nullable();
            $table->timestamp('draft_ready_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'draft_ready_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contents');
    }
};
