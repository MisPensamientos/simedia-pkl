<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->dropUnique('sentiment_posts_user_id_keyword_short_code_unique');
            $table->string('platform', 32)->default('instagram')->after('short_code');
            $table->string('url_hash', 64)->nullable()->after('url');
            $table->string('keyword', 60)->nullable()->change();
            $table->text('url')->nullable()->change();
        });

        DB::table('sentiment_posts')
            ->select(['id', 'url', 'short_code'])
            ->orderBy('id')
            ->each(function (object $post): void {
                DB::table('sentiment_posts')->where('id', $post->id)->update([
                    'url_hash' => hash('sha256', (string) ($post->url ?: $post->short_code)),
                ]);
            });

        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->unique(['user_id', 'url_hash'], 'sentiment_posts_user_id_url_hash_unique');
            $table->index(['user_id', 'synced_at'], 'sentiment_posts_user_id_synced_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('sentiment_posts', function (Blueprint $table): void {
            $table->dropUnique('sentiment_posts_user_id_url_hash_unique');
            $table->dropIndex('sentiment_posts_user_id_synced_at_index');
            $table->dropColumn(['platform', 'url_hash']);
            $table->string('keyword', 60)->nullable(false)->change();
            $table->string('url', 255)->nullable()->change();
            $table->unique(['user_id', 'keyword', 'short_code']);
        });
    }
};
