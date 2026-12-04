<?php

use App\Services\RoleSeederService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(RoleSeederService::class)->migrateAllBusinesses();
    }

    public function down(): void
    {
        // Data migration — no rollback.
    }
};
