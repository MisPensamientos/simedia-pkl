<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('reference_type', 20);
            $table->string('reference_label');
            $table->string('reference_url', 2048)->nullable();
            $table->string('reference_image', 2048)->nullable();
            $table->text('reference_summary')->nullable();
            $table->string('format', 30);
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('total')->default(0);
            $table->unsignedSmallInteger('completed')->default(0);
            $table->unsignedSmallInteger('failed')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('content_batch_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('queued');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['content_batch_id', 'instagram_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_batch_items');
        Schema::dropIfExists('content_batches');
    }
};
