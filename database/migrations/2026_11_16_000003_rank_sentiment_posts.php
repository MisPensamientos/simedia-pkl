<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The ten posts a keyword search currently shows, and the score that put them there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->unsignedTinyInteger('rank')->nullable()->after('comments');
            $table->unsignedBigInteger('score')->default(0)->after('rank');
            $table->dateTime('ranked_at')->nullable()->after('score');
            $table->index(['user_id', 'keyword', 'rank']);
        });
    }

    public function down(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'keyword', 'rank']);
            $table->dropColumn(['rank', 'score', 'ranked_at']);
        });
    }
};
