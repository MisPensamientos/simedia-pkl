<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Performance for one published post on one day.
 *
 * A row per post per day, so the charts can sum any window without recomputing a lifetime total,
 * and the "last 7 days" filter means the same thing here as it does on Content.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_metrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instagram_account_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->unsignedInteger('likes')->default(0);
            $table->unsignedInteger('comments')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();

            $table->unique(['content_id', 'date']);
            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_metrics');
    }
};
