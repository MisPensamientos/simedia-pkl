<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logical publications and their attempts.
 *
 * A `schedule` is the publication the reader sees; an `attempt` is one try at sending it. Status is
 * recorded on attempts and rolled up onto the schedule, so a retry never erases history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instagram_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state');
            $table->dateTime('scheduled_at')->nullable();
            $table->string('mode')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'state']);
            $table->index(['content_id', 'created_at']);
        });

        Schema::create('publication_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number')->default(1);
            $table->string('state');
            $table->text('detail')->nullable();
            $table->string('external_container_id')->nullable();
            $table->string('external_post_id')->nullable();
            $table->text('publication_url')->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'attempt_number']);
        });

        Schema::create('publication_state_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('publication_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_state')->nullable();
            $table->string('to_state');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['schedule_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_state_logs');
        Schema::dropIfExists('publication_attempts');
        Schema::dropIfExists('schedules');
    }
};
