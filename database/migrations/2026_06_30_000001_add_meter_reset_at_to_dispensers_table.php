<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispensers', function (Blueprint $table) {
            $table->timestamp('meter_reset_at')->nullable()->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('dispensers', function (Blueprint $table) {
            $table->dropColumn('meter_reset_at');
        });
    }
};
