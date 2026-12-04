<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (AdminUser::query()->where('email', 'admin@pumpmaster.local')->exists()) {
            return;
        }

        AdminUser::query()->create([
            'name' => 'Platform Admin',
            'email' => 'admin@pumpmaster.local',
            'password' => Hash::make('AdminPass123!'),
            'role' => AdminUser::ROLE_SUPERADMIN,
            'is_active' => true,
        ]);
    }
}
