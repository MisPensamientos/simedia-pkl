<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('contents')
            ->where('aspect', '16/9')
            ->update(['aspect' => '4/5']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Irreversible data normalization: 16/9 is no longer a supported Content aspect.
    }
};
