<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table) {
            $table->string('aspect', 16)->nullable()->after('slide_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table) {
            $table->dropColumn('aspect');
        });
    }
};
