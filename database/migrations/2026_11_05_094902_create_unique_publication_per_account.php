<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One publication per content and account.
 *
 * `PublicationService::retry()` reopens this row instead of inserting a second one; the database
 * is what holds that rule when two requests arrive at the same moment. Postgres does not lock a
 * row that does not exist yet, so the application-level check alone cannot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table): void {
            $table->unique(['content_id', 'instagram_account_id']);
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table): void {
            $table->dropUnique(['content_id', 'instagram_account_id']);
        });
    }
};
