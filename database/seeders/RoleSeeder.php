<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Role; // ← PENTING: Tambahkan ini

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $defaultPermissions = Role::getDefaultPermissions();

        foreach ($defaultPermissions as $roleName => $permissions) {
            Role::updateOrCreate(
                ['name' => $roleName],
                [
                    'display_name' => ucfirst($roleName),
                    'description' => "Default {$roleName} role",
                    'permissions' => $permissions,
                    'is_active' => true,
                ]
            );
        }

        $this->command->info('Roles seeded successfully.');
    }
}