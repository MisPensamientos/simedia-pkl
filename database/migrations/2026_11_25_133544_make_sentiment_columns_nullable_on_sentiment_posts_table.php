<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->string('sentiment', 8)->nullable()->change();
            $table->string('sentiment_reason', 200)->nullable()->change();
            $table->dateTime('sentiment_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->string('sentiment', 8)->nullable(false)->change();
            $table->string('sentiment_reason', 200)->nullable(false)->change();
            $table->dateTime('sentiment_at')->nullable(false)->change();
        });
    }
};
