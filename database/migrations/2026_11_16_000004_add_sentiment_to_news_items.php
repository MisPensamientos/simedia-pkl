<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The same two-class verdict the Sentiment page prints on Instagram posts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_items', function (Blueprint $table): void {
            $table->string('sentiment', 8)->nullable()->after('summary');
            $table->string('sentiment_reason', 200)->nullable()->after('sentiment');
            $table->dateTime('sentiment_at')->nullable()->after('sentiment_reason');
        });
    }

    public function down(): void
    {
        Schema::table('news_items', function (Blueprint $table): void {
            $table->dropColumn(['sentiment', 'sentiment_reason', 'sentiment_at']);
        });
    }
};
