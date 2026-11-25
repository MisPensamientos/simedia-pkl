<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_batches', function (Blueprint $table): void {
            $table->string('reference_source', 120)->nullable()->after('reference_label');
        });

        Schema::table('content_batch_items', function (Blueprint $table): void {
            $table->string('reference_source', 120)->nullable()->after('reference_label');
        });

        Schema::table('content_versions', function (Blueprint $table): void {
            $table->json('slide_show_source')->nullable()->after('show_source');
            $table->json('slide_sources')->nullable()->after('slide_show_source');
        });
    }

    public function down(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->dropColumn(['slide_show_source', 'slide_sources']);
        });

        Schema::table('content_batch_items', function (Blueprint $table): void {
            $table->dropColumn('reference_source');
        });

        Schema::table('content_batches', function (Blueprint $table): void {
            $table->dropColumn('reference_source');
        });
    }
};
