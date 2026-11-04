<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The columns an image batch and its slides need to be auditable.
 *
 * `narvia-v1` keeps the version a batch was built from, the prompt each slide was drawn with, and
 * the stored output. Without them a finished batch cannot explain what it asked for or where the
 * bytes went.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('image_generation_batches', function (Blueprint $table): void {
            $table->foreignId('version_id')->nullable()->after('content_id')
                ->constrained('content_versions')->nullOnDelete();
        });

        Schema::table('image_generations', function (Blueprint $table): void {
            $table->text('prompt')->nullable()->after('status');
            $table->json('output')->nullable()->after('prompt');
        });
    }

    public function down(): void
    {
        Schema::table('image_generations', function (Blueprint $table): void {
            $table->dropColumn(['prompt', 'output']);
        });

        Schema::table('image_generation_batches', function (Blueprint $table): void {
            $table->dropForeign(['version_id']);
            $table->dropColumn('version_id');
        });
    }
};
