<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispensers', function (Blueprint $table) {
            if (Schema::hasColumn('dispensers', 'current_level')) {
                $table->dropColumn('current_level');
            }
            if (Schema::hasColumn('dispensers', 'prev_level')) {
                $table->dropColumn('prev_level');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dispensers', function (Blueprint $table) {
            if (! Schema::hasColumn('dispensers', 'current_level')) {
                $table->string('current_level')->default('0');
            }
            if (! Schema::hasColumn('dispensers', 'prev_level')) {
                $table->string('prev_level')->default('0');
            }
        });
    }
};
