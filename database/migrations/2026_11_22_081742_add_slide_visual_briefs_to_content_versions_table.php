<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The English visual brief per slide, written by the text model next to the copy.
 *
 * Nullable with no backfill: older versions keep working through the builder's fallback, and a
 * missing brief must stay distinguishable from an empty one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_versions', function (Blueprint $table) {
            $table->json('slide_visual_briefs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('content_versions', function (Blueprint $table) {
            $table->dropColumn('slide_visual_briefs');
        });
    }
};
