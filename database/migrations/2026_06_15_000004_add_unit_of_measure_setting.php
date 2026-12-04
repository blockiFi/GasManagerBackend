<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('settings')->where('name', 'unit_of_measure')->exists();

        if (! $exists) {
            DB::table('settings')->insert([
                'name' => 'unit_of_measure',
                'type' => 'string',
                'default' => 'kg',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('name', 'unit_of_measure')->delete();
    }
};
