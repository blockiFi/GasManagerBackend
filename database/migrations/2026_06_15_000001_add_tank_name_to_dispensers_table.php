<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispensers', function (Blueprint $table) {
            if (! Schema::hasColumn('dispensers', 'tank_name')) {
                $table->string('tank_name')->nullable()->after('name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dispensers', function (Blueprint $table) {
            if (Schema::hasColumn('dispensers', 'tank_name')) {
                $table->dropColumn('tank_name');
            }
        });
    }
};
