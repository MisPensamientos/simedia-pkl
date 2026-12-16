<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('content_batches', function (Blueprint $table): void {
            $table->json('uploaded_media')->nullable()->after('reference_image');
            $table->boolean('apply_template')->default(true)->after('image_source');
            $table->string('auto_publish_mode', 24)->nullable()->after('apply_template');
            $table->unsignedSmallInteger('stagger_minutes')->nullable()->after('auto_publish_mode');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('content_batches', function (Blueprint $table): void {
            $table->dropColumn([
                'uploaded_media',
                'apply_template',
                'auto_publish_mode',
                'stagger_minutes',
            ]);
        });
    }
};
