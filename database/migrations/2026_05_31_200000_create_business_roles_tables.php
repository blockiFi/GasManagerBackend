<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_roles', function (Blueprint $table) {
            $table->id();
            $table->string('business_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['business_id', 'name']);
        });

        Schema::create('business_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->string('permission_key');
            $table->timestamps();

            $table->foreign('role_id')->references('id')->on('business_roles')->cascadeOnDelete();
            $table->unique(['role_id', 'permission_key']);
        });

        Schema::create('business_user_roles', function (Blueprint $table) {
            $table->id();
            $table->string('user_id');
            $table->string('business_id');
            $table->unsignedBigInteger('role_id');
            $table->string('location_id')->nullable();
            $table->timestamps();

            $table->foreign('role_id')->references('id')->on('business_roles')->cascadeOnDelete();
            $table->index(['user_id', 'business_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_user_roles');
        Schema::dropIfExists('business_role_permissions');
        Schema::dropIfExists('business_roles');
    }
};
