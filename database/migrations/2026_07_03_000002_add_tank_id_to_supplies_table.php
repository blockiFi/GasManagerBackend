<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            $table->string('tank_id')->nullable()->after('location_id');
            $table->string('dispenser_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            $table->dropColumn('tank_id');
            $table->string('dispenser_id')->nullable(false)->change();
        });
    }
};
