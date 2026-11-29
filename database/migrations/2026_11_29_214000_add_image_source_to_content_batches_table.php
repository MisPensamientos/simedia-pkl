<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_batches', function (Blueprint $table): void {
            $table->string('image_source', 32)->default('ai')->after('image_style');
        });

        Schema::table('content_batch_items', function (Blueprint $table): void {
            $table->dropUnique(['content_batch_id', 'instagram_account_id']);
            $table->index(['content_batch_id', 'instagram_account_id']);
        });
    }

    public function down(): void
    {
        Schema::table('content_batch_items', function (Blueprint $table): void {
            $table->dropIndex(['content_batch_id', 'instagram_account_id']);
            $table->unique(['content_batch_id', 'instagram_account_id']);
        });

        Schema::table('content_batches', function (Blueprint $table): void {
            $table->dropColumn('image_source');
        });
    }
};
