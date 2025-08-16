<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Role;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $superadminRole = Role::where('name', 'superadmin')->first();
        $adminRole = Role::where('name', 'admin')->first();
        $userRole = Role::where('name', 'user')->first();

        // Create superadmin user
        User::updateOrCreate(
            ['email' => 'superadmin@company.com'],
            [
                'name' => 'Super Administrator',
                'password' => Hash::make('password123'),
                'role_id' => $superadminRole->id,
                'employee_id' => 'SA001',
                'department' => 'IT',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        // Create admin user
        User::updateOrCreate(
            ['email' => 'admin@company.com'],
            [
                'name' => 'Administrator',
                'password' => Hash::make('password123'),
                'role_id' => $adminRole->id,
                'employee_id' => 'AD001',
                'department' => 'Operations',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        // Create regular user
        User::updateOrCreate(
            ['email' => 'user@company.com'],
            [
                'name' => 'Regular User',
                'password' => Hash::make('password123'),
                'role_id' => $userRole->id,
                'employee_id' => 'US001',
                'department' => 'Field Operations',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $this->command->info('Users seeded successfully.');
    }
}
