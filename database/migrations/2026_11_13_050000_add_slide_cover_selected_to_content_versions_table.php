<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->json('slide_cover_selected')->nullable()->after('slide_covers');
        });
    }

    public function down(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->dropColumn('slide_cover_selected');
        });
    }
};
