<?php

namespace Database\Seeders;

use App\Models\Role;  // ← Tambahkan ini
use App\Models\User;  // ← Tambahkan ini  
use App\Models\Asset; // ← Tambahkan ini
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            UserSeeder::class,
            AssetSeeder::class,
        ]);
    }
}