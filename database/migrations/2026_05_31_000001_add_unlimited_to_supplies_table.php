<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            if (! Schema::hasColumn('supplies', 'unlimited')) {
                $table->boolean('unlimited')->default(false)->after('sold');
            }
            if (! Schema::hasColumn('supplies', 'unit_cost')) {
                $table->string('unit_cost')->nullable()->after('unlimited');
            }
        });
    }

    public function down(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            if (Schema::hasColumn('supplies', 'unit_cost')) {
                $table->dropColumn('unit_cost');
            }
            if (Schema::hasColumn('supplies', 'unlimited')) {
                $table->dropColumn('unlimited');
            }
        });
    }
};
