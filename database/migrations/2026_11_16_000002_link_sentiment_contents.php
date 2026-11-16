<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A stance now owns a real Content draft instead of a text blob.
 *
 * The AI pipeline writes versions and images under `contents`; pointing at that row is the only
 * honest record of what the operator generated. Deleting the draft clears the slot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->foreignId('contra_content_id')->nullable()->after('sentiment_at')
                ->constrained('contents')->nullOnDelete();
            $table->foreignId('pro_content_id')->nullable()->after('contra_content_id')
                ->constrained('contents')->nullOnDelete();
            $table->dropColumn(['contra', 'pro']);
        });
    }

    public function down(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->json('contra')->nullable()->after('sentiment_at');
            $table->json('pro')->nullable()->after('contra');
            $table->dropConstrainedForeignId('contra_content_id');
            $table->dropConstrainedForeignId('pro_content_id');
        });
    }
};
