<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per AI action an admin has configured. Actions without a
        // row use the defaults in config/ai.php.
        Schema::create('ai_action_settings', function (Blueprint $table) {
            $table->id();
            $table->string('action', 100)->unique();
            $table->string('provider', 32);
            $table->string('model', 100);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_action_settings');
    }
};
