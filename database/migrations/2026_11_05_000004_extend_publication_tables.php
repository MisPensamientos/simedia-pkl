<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The columns a publication needs to record its own history.
 *
 * `published_at` and `cancelled_at` answer "when", not just "what"; `attempted_at` and `error` let
 * an attempt explain itself. The unique attempt number is what makes a retry add a row instead of
 * overwriting one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table): void {
            $table->dateTime('published_at')->nullable()->after('scheduled_at');
            $table->dateTime('cancelled_at')->nullable()->after('published_at');
        });

        Schema::table('publication_attempts', function (Blueprint $table): void {
            $table->dateTime('attempted_at')->nullable()->after('state');
            $table->text('error')->nullable()->after('publication_url');
        });
    }

    public function down(): void
    {
        Schema::table('publication_attempts', function (Blueprint $table): void {
            $table->dropColumn(['attempted_at', 'error']);
        });

        Schema::table('schedules', function (Blueprint $table): void {
            $table->dropColumn(['published_at', 'cancelled_at']);
        });
    }
};
