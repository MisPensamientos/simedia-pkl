<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The classifier's verdict for one scraped reference.
 *
 * Nullable on purpose: rows written before this column existed have no verdict, and calling them
 * "rejected" would be a claim nobody made. A refresh always writes true or false.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_posts', function (Blueprint $table): void {
            $table->boolean('usable')->nullable()->after('image_urls');
        });
    }

    public function down(): void
    {
        Schema::table('instagram_posts', function (Blueprint $table): void {
            $table->dropColumn('usable');
        });
    }
};
