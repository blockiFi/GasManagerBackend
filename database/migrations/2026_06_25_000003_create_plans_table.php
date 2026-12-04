<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->unsignedInteger('price_kobo');
            $table->unsignedInteger('amount_ngn');
            $table->unsignedInteger('max_locations')->nullable();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        $plans = config('plans', []);
        $sort = 0;
        foreach ($plans as $key => $plan) {
            DB::table('plans')->insert([
                'key' => $key,
                'name' => $plan['name'],
                'price_kobo' => $plan['amount_kobo'],
                'amount_ngn' => $plan['amount_ngn'],
                'max_locations' => $plan['max_locations'],
                'description' => $plan['description'] ?? null,
                'is_active' => true,
                'sort' => $sort++,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
