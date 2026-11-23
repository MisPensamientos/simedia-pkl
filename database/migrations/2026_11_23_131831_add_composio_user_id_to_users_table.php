<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('composio_user_id', 64)->nullable()->unique()->after('id');
        });

        // Backfill existing users with their legacy `(string) id` so active Composio connections
        // created before this migration stay bound to the same Composio user identifier.
        DB::table('users')
            ->whereNull('composio_user_id')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('users')
                        ->where('id', $row->id)
                        ->update(['composio_user_id' => (string) $row->id]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['composio_user_id']);
            $table->dropColumn('composio_user_id');
        });
    }
};
