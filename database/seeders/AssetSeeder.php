<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Asset;

class AssetSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $assets = [
            [
                'name' => 'Motorola Two-Way Radio',
                'category' => 'Communication',
                'description' => 'Professional two-way radio for field communication',
                'manufacturer' => 'Motorola',
                'model' => 'GP340',
                'purchase_price' => 250.00,
                'purchase_date' => '2024-01-15',
                'specifications' => [
                    'frequency' => 'VHF/UHF',
                    'channels' => '16',
                    'battery_life' => '12 hours',
                ],
            ],
            [
                'name' => 'Safety Helmet',
                'category' => 'Safety',
                'description' => 'Hard hat with ventilation and chin strap',
                'manufacturer' => '3M',
                'model' => 'H-700',
                'purchase_price' => 45.00,
                'purchase_date' => '2024-02-01',
                'specifications' => [
                    'material' => 'HDPE',
                    'color' => 'White',
                    'size' => 'Adjustable',
                ],
            ],
            [
                'name' => 'Tablet Computer',
                'category' => 'Electronics',
                'description' => 'Rugged tablet for field data collection',
                'manufacturer' => 'Panasonic',
                'model' => 'Toughbook CF-20',
                'purchase_price' => 1200.00,
                'purchase_date' => '2024-01-20',
                'specifications' => [
                    'screen_size' => '10.1 inch',
                    'storage' => '128GB SSD',
                    'ram' => '8GB',
                    'waterproof' => 'IP65',
                ],
            ],
            [
                'name' => 'GPS Device',
                'category' => 'Navigation',
                'description' => 'Handheld GPS for surveying and navigation',
                'manufacturer' => 'Garmin',
                'model' => 'GPSMAP 64st',
                'purchase_price' => 300.00,
                'purchase_date' => '2024-03-01',
                'specifications' => [
                    'accuracy' => '3 meters',
                    'battery_life' => '16 hours',
                    'memory' => '8GB',
                ],
            ],
            [
                'name' => 'Tool Kit',
                'category' => 'Tools',
                'description' => 'Complete mechanic tool set',
                'manufacturer' => 'Craftsman',
                'model' => 'CMMT12024',
                'purchase_price' => 150.00,
                'purchase_date' => '2024-02-15',
                'specifications' => [
                    'pieces' => '24',
                    'case_type' => 'Metal',
                    'warranty' => 'Lifetime',
                ],
            ],
        ];

        foreach ($assets as $assetData) {
            $assetData['asset_code'] = \App\Models\Asset::generateAssetCode($assetData['category']);
            $assetData['status'] = 'available';
            
            \App\Models\Asset::create($assetData);
        }

        $this->command->info('Assets seeded successfully.');
    }
}