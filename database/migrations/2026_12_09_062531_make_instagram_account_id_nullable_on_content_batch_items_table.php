<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_batch_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('instagram_account_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('content_batch_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('instagram_account_id')->nullable(false)->change();
        });
    }
};
