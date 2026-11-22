<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->dropUnique('templates_slug_unique');
            $table->unique(['user_id', 'slug']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('default_templates_seeded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->dropUnique('templates_user_id_slug_unique');
            $table->unique('slug');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('default_templates_seeded_at');
        });
    }
};
