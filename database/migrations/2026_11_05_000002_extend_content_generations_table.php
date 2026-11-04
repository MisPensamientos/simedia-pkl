<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The columns a text generation needs to be auditable and pollable.
 *
 * `narvia-v1` stores the request `scope`, a snapshot of what the model was given, and which version
 * the result became. Without them a completed generation says nothing about what it was asked, so
 * the job cannot be debugged once the content has moved on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_generations', function (Blueprint $table): void {
            $table->string('scope', 20)->default('all')->after('status');
            $table->json('input')->nullable()->after('scope');
            $table->foreignId('version_id')->nullable()->after('input')
                ->constrained('content_versions')->nullOnDelete();
            $table->string('provider', 50)->nullable()->after('version_id');
            $table->string('model', 100)->nullable()->after('provider');
        });
    }

    public function down(): void
    {
        Schema::table('content_generations', function (Blueprint $table): void {
            $table->dropForeign(['version_id']);
            $table->dropColumn(['scope', 'input', 'version_id', 'provider', 'model']);
        });
    }
};
