<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->string('photo_credit', 160)->nullable()->after('cover_handle');
            $table->boolean('show_source')->default(false)->after('photo_credit');
            $table->boolean('credit_in_caption')->default(false)->after('show_source');
        });
    }

    public function down(): void
    {
        Schema::table('content_versions', function (Blueprint $table): void {
            $table->dropColumn(['photo_credit', 'show_source', 'credit_in_caption']);
        });
    }
};
