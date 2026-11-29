<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('image_generation_batches', function (Blueprint $table): void {
            $table->string('image_source', 32)->default('ai')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('image_generation_batches', function (Blueprint $table): void {
            $table->dropColumn('image_source');
        });
    }
};
