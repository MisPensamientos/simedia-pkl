<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_accounts', function (Blueprint $table): void {
            $table->unsignedBigInteger('followers_count')->nullable()->after('last_verified_at');
            $table->unsignedBigInteger('follows_count')->nullable()->after('followers_count');
            $table->unsignedBigInteger('media_count')->nullable()->after('follows_count');
            $table->json('insights_summary')->nullable()->after('media_count');
            $table->timestamp('insights_synced_at')->nullable()->after('insights_summary');
        });

        Schema::create('instagram_account_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_media_id', 64);
            $table->string('media_type', 32)->default('IMAGE');
            $table->string('media_product_type', 32)->nullable();
            $table->text('caption')->nullable();
            $table->text('media_url')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->string('permalink', 512)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('reach')->default(0);
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('shares')->default(0);
            $table->unsignedBigInteger('saved')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['instagram_account_id', 'external_media_id'], 'ig_account_media_unique');
            $table->index(['user_id', 'instagram_account_id', 'published_at'], 'ig_account_media_user_acct_pub_idx');
        });

        Schema::create('instagram_account_daily_insights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('reach')->default(0);
            $table->integer('follower_count')->default(0);
            $table->timestamps();

            $table->unique(['instagram_account_id', 'date'], 'ig_account_daily_insights_unique');
            $table->index(['user_id', 'date'], 'ig_account_daily_insights_user_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_account_daily_insights');
        Schema::dropIfExists('instagram_account_media');

        Schema::table('instagram_accounts', function (Blueprint $table): void {
            $table->dropColumn([
                'followers_count',
                'follows_count',
                'media_count',
                'insights_summary',
                'insights_synced_at',
            ]);
        });
    }
};
