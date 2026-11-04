<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per article per edition.
 *
 * `url` alone was the identity, which held while only a national edition existed. A local edition
 * is carved out of the same national articles, so the same URL belongs to two editions at once and
 * the two rows overwrote each other: whichever edition ran last won, and the other silently
 * disappeared. The identity is therefore the URL together with the edition it was filed under.
 *
 * The index is written as raw SQL for two reasons. SQLite rebuilds the table for each index change,
 * so a drop and a create cannot share one `Schema::table` call. And `location_id` is NULL on national
 * rows, which a plain three-column index does not constrain at all: in SQL two NULLs never compare
 * equal, so the same national article is accepted any number of times. `COALESCE(location_id, '')`
 * turns the missing province into a value the index can compare.
 */
return new class extends Migration
{
    private const INDEX = 'news_items_url_scope_location_id_unique';

    public function up(): void
    {
        Schema::table('news_items', function (Blueprint $table): void {
            $table->dropUnique(['url']);
        });

        DB::statement(
            'CREATE UNIQUE INDEX '.self::INDEX." ON news_items (url, scope, COALESCE(location_id, ''))"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::INDEX);

        Schema::table('news_items', function (Blueprint $table): void {
            $table->unique('url');
        });
    }
};
