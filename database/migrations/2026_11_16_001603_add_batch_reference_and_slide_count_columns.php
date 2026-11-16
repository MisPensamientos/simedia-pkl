<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_batches', function (Blueprint $table): void {
            $table->unsignedTinyInteger('slide_count')->nullable()->after('format');
        });

        Schema::table('content_batch_items', function (Blueprint $table): void {
            $table->string('reference_label')->nullable()->after('instagram_account_id');
            $table->string('reference_url', 2048)->nullable()->after('reference_label');
            $table->string('reference_image', 2048)->nullable()->after('reference_url');
            $table->text('reference_summary')->nullable()->after('reference_image');
            $table->unsignedBigInteger('reference_id')->nullable()->after('reference_summary');
        });
    }

    public function down(): void
    {
        Schema::table('content_batches', function (Blueprint $table): void {
            $table->dropColumn('slide_count');
        });

        Schema::table('content_batch_items', function (Blueprint $table): void {
            $table->dropColumn(['reference_label', 'reference_url', 'reference_image', 'reference_summary', 'reference_id']);
        });
    }
};
