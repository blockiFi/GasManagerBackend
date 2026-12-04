<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tanks')) {
            return;
        }

        Schema::create('tanks', function (Blueprint $table) {
            $table->id();
            $table->string('business_id');
            $table->string('location_id');
            $table->string('name');
            $table->string('capacity');
            $table->string('current_level')->default('0');
            $table->string('prev_level')->default('0');
            $table->string('empty_sale')->default('false');
            $table->string('active')->default('1');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tanks');
    }
};
