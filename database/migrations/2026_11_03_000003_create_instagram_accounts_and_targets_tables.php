<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a post goes, and the final assets frozen for that destination.
 *
 * `narvia-v1` also stores a Composio connected-account id here; this port has no Composio yet, so
 * the account id is nullable and carries whatever the frontend sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('connected_account_id')->nullable()->unique();
            $table->string('ig_user_id')->nullable();
            $table->string('username')->nullable();
            $table->text('profile_picture_url')->nullable();
            // The three columns the Accounts page reads and narvia-v1 never needed.
            $table->string('location')->nullable();
            $table->string('platform')->default('instagram');
            $table->string('template_id')->nullable();
            $table->string('status')->default('disconnected');
            $table->string('external_status')->nullable();
            $table->dateTime('connected_at')->nullable();
            $table->dateTime('last_verified_at')->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('superseded_at')->nullable();
            $table->string('superseded_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('content_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->string('template_id')->nullable();
            $table->json('media_urls')->nullable();
            $table->text('preview_url')->nullable();
            $table->timestamps();

            $table->unique(['content_id', 'instagram_account_id']);
            $table->index(['instagram_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_targets');
        Schema::dropIfExists('instagram_accounts');
    }
};
