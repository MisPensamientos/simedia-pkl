<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 64)->nullable()->unique()->after('name');
        });

        $used = [];
        $users = DB::table('users')->orderBy('id')->get(['id', 'email']);

        foreach ($users as $user) {
            $local = strtolower((string) strtok((string) $user->email, '@'));
            $base = preg_replace('/[^a-z0-9._-]+/', '', $local) ?: 'user';
            $base = substr($base, 0, 56);
            $candidate = $base;
            $suffix = 2;

            while (isset($used[$candidate])) {
                $candidate = substr($base, 0, 56).$suffix;
                $suffix++;
            }

            $used[$candidate] = true;

            DB::table('users')
                ->where('id', $user->id)
                ->update(['username' => $candidate]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
