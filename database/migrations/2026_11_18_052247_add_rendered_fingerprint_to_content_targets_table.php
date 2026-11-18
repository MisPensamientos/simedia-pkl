<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_targets', function (Blueprint $table): void {
            $table->string('rendered_fingerprint', 64)->nullable()->after('rendered_media_urls');
        });
    }

    public function down(): void
    {
        Schema::table('content_targets', function (Blueprint $table): void {
            $table->dropColumn('rendered_fingerprint');
        });
    }
};
