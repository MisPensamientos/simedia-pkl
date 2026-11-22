<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->json('slide_template_enabled')->nullable()->after('slide_template_overlays');
        });
    }

    public function down(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->dropColumn('slide_template_enabled');
        });
    }
};
