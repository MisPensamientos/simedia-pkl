<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI work tables: one text generation per request, one image batch per slide set.
 *
 * The generation tables keep their own status vocabulary (`pending` … `failed`) because they
 * describe progress, not publication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_generations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->json('output')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['content_id', 'created_at']);
        });

        Schema::create('image_generation_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->string('provider')->default('cloudflare');
            $table->string('aspect')->default('4/5');
            $table->unsignedSmallInteger('slide_count')->default(1);
            $table->json('scene_plan')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['content_id', 'created_at']);
        });

        Schema::create('image_generations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('image_generation_batches')->cascadeOnDelete();
            $table->unsignedSmallInteger('slide_index')->default(0);
            $table->string('status')->default('pending');
            $table->string('url')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();

            $table->index(['batch_id', 'slide_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_generations');
        Schema::dropIfExists('image_generation_batches');
        Schema::dropIfExists('content_generations');
    }
};
