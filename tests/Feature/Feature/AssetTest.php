<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use App\Models\Asset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AssetTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected $adminUser;
    protected $regularUser;
    protected $adminToken;
    protected $userToken;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->createRoles();
        $this->createTestUsers();
        $this->createTestAssets();
    }

    private function createRoles()
    {
        Role::create([
            'name' => 'admin',
            'display_name' => 'Administrator',
            'permissions' => [
                'assets.create', 'assets.read', 'assets.update', 'assets.delete',
                'assignments.create', 'assignments.read', 'assignments.update'
            ],
            'is_active' => true,
        ]);

        Role::create([
            'name' => 'user',
            'display_name' => 'User',
            'permissions' => ['assets.read', 'assignments.read'],
            'is_active' => true,
        ]);
    }

    private function createTestUsers()
    {
        $adminRole = Role::where('name', 'admin')->first();
        $userRole = Role::where('name', 'user')->first();

        $this->adminUser = User::create([
            'name' => 'Admin User',
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'employee_id' => 'AD001',
        ]);

        $this->regularUser = User::create([
            'name' => 'Regular User',
            'email' => 'user@test.com',
            'password' => Hash::make('password123'),
            'role_id' => $userRole->id,
            'status' => 'active',
            'employee_id' => 'US001',
        ]);

        $this->adminToken = $this->adminUser->createToken('admin-token')->plainTextToken;
        $this->userToken = $this->regularUser->createToken('user-token')->plainTextToken;
    }

    private function createTestAssets()
    {
        Asset::create([
            'asset_code' => 'COM001',
            'name' => 'Test Radio',
            'description' => 'Test radio for communication',
            'category' => 'Communication',
            'status' => 'available',
            'manufacturer' => 'Motorola',
            'model' => 'GP340',
            'purchase_price' => 250.00,
            'purchase_date' => '2024-01-15',
            'specifications' => ['frequency' => 'VHF', 'channels' => '16']
        ]);

        Asset::create([
            'asset_code' => 'SAF001',
            'name' => 'Safety Helmet',
            'description' => 'Hard hat for safety',
            'category' => 'Safety',
            'status' => 'assigned',
            'manufacturer' => '3M',
            'model' => 'H-700',
            'purchase_price' => 45.00,
            'purchase_date' => '2024-02-01',
        ]);
    }

    /** @test */
    public function admin_can_list_all_assets()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'data' => [
                            '*' => [
                                'id',
                                'asset_code',
                                'name',
                                'category',
                                'status',
                                'manufacturer',
                                'model'
                            ]
                        ],
                        'current_page',
                        'per_page',
                        'total'
                    ]
                ])
                ->assertJson(['success' => true]);

        $this->assertEquals(2, $response->json('data.total'));
    }

    /** @test */
    public function user_can_list_assets_with_read_permission()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->userToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets');

        $response->assertStatus(200)
                ->assertJson(['success' => true]);
    }

    /** @test */
    public function unauthenticated_user_cannot_access_assets()
    {
        $response = $this->getJson('/api/v1/assets');

        $response->assertStatus(401)
                ->assertJson([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ]);
    }

    /** @test */
    public function admin_can_create_new_asset()
    {
        $assetData = [
            'name' => 'Test Tablet',
            'description' => 'Rugged tablet for field work',
            'category' => 'Electronics',
            'manufacturer' => 'Panasonic',
            'model' => 'Toughbook',
            'purchase_price' => 1200.00,
            'purchase_date' => '2024-08-01',
            'specifications' => [
                'screen_size' => '10.1 inch',
                'storage' => '128GB',
                'waterproof' => 'IP65'
            ]
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assets', $assetData);

        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'asset_code',
                        'name',
                        'category',
                        'status'
                    ]
                ])
                ->assertJson([
                    'success' => true,
                    'message' => 'Asset created successfully'
                ]);

        $this->assertDatabaseHas('assets', [
            'name' => 'Test Tablet',
            'category' => 'Electronics',
            'status' => 'available'
        ]);

        // Check asset code is generated
        $this->assertNotNull($response->json('data.asset_code'));
        $this->assertStringStartsWith('ELE', $response->json('data.asset_code'));
    }

    /** @test */
    public function regular_user_cannot_create_asset()
    {
        $assetData = [
            'name' => 'Test Asset',
            'category' => 'Test',
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->userToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assets', $assetData);

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Insufficient permissions'
                ]);
    }

    /** @test */
    public function asset_creation_validates_required_fields()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assets', []);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name', 'category']);
    }

    /** @test */
    public function asset_creation_validates_purchase_price_format()
    {
        $assetData = [
            'name' => 'Test Asset',
            'category' => 'Test',
            'purchase_price' => 'invalid_price'
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assets', $assetData);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['purchase_price']);
    }

    /** @test */
    public function admin_can_view_specific_asset()
    {
        $asset = Asset::first();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson("/api/v1/assets/{$asset->id}");

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'id',
                        'asset_code',
                        'name',
                        'description',
                        'category',
                        'status',
                        'specifications',
                        'assignments'
                    ]
                ])
                ->assertJson([
                    'success' => true,
                    'data' => [
                        'id' => $asset->id,
                        'name' => $asset->name
                    ]
                ]);
    }

    /** @test */
    public function admin_can_update_asset()
    {
        $asset = Asset::first();
        $updateData = [
            'name' => 'Updated Asset Name',
            'status' => 'maintenance',
            'purchase_price' => 300.00
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->putJson("/api/v1/assets/{$asset->id}", $updateData);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Asset updated successfully'
                ]);

        $this->assertDatabaseHas('assets', [
            'id' => $asset->id,
            'name' => 'Updated Asset Name',
            'status' => 'maintenance',
            'purchase_price' => 300.00
        ]);
    }

    /** @test */
    public function regular_user_cannot_update_asset()
    {
        $asset = Asset::first();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->userToken,
            'Accept' => 'application/json'
        ])->putJson("/api/v1/assets/{$asset->id}", ['name' => 'Updated Name']);

        $response->assertStatus(403);
    }

    /** @test */
    public function admin_can_delete_available_asset()
    {
        $asset = Asset::where('status', 'available')->first();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->deleteJson("/api/v1/assets/{$asset->id}");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Asset deleted successfully'
                ]);

        $this->assertSoftDeleted('assets', ['id' => $asset->id]);
    }

    /** @test */
    public function admin_cannot_delete_assigned_asset()
    {
        $asset = Asset::where('status', 'assigned')->first();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->deleteJson("/api/v1/assets/{$asset->id}");

        $response->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => 'Cannot delete asset that is currently assigned'
                ]);

        $this->assertDatabaseHas('assets', ['id' => $asset->id]);
    }

    /** @test */
    public function assets_can_be_filtered_by_status()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets?status=available');

        $response->assertStatus(200);
        
        $assets = $response->json('data.data');
        foreach ($assets as $asset) {
            $this->assertEquals('available', $asset['status']);
        }
    }

    /** @test */
    public function assets_can_be_filtered_by_category()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets?category=Communication');

        $response->assertStatus(200);
        
        $assets = $response->json('data.data');
        foreach ($assets as $asset) {
            $this->assertEquals('Communication', $asset['category']);
        }
    }

    /** @test */
    public function assets_can_be_searched()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets/search?query=radio');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        '*' => [
                            'id',
                            'asset_code',
                            'name',
                            'category'
                        ]
                    ]
                ]);

        $assets = $response->json('data');
        $this->assertTrue(count($assets) > 0);
        
        // Check if search results contain the query
        $found = false;
        foreach ($assets as $asset) {
            if (stripos($asset['name'], 'radio') !== false) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found);
    }

    /** @test */
    public function search_requires_minimum_query_length()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets/search?query=a');

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['query']);
    }

    /** @test */
    public function asset_statistics_are_accessible_to_authorized_users()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets/statistics');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'total_assets',
                        'available_assets',
                        'assigned_assets',
                        'maintenance_assets',
                        'damaged_assets',
                        'by_category',
                        'recent_additions'
                    ]
                ]);

        $data = $response->json('data');
        $this->assertEquals(2, $data['total_assets']);
        $this->assertEquals(1, $data['available_assets']);
        $this->assertEquals(1, $data['assigned_assets']);
    }

    /** @test */
    public function asset_pagination_works_correctly()
    {
        // Create more assets to test pagination
        Asset::factory()->count(20)->create();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets?per_page=5&page=1');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'data' => [
                        'data',
                        'current_page',
                        'per_page',
                        'total',
                        'last_page'
                    ]
                ]);

        $this->assertEquals(5, count($response->json('data.data')));
        $this->assertEquals(1, $response->json('data.current_page'));
        $this->assertEquals(5, $response->json('data.per_page'));
    }

    /** @test */
    public function asset_code_is_unique_and_auto_generated()
    {
        $assetData = [
            'name' => 'Test Asset 1',
            'category' => 'Communication'
        ];

        $response1 = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assets', $assetData);

        $response2 = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assets', $assetData);

        $response1->assertStatus(201);
        $response2->assertStatus(201);

        $asset1Code = $response1->json('data.asset_code');
        $asset2Code = $response2->json('data.asset_code');

        $this->assertNotEquals($asset1Code, $asset2Code);
        $this->assertStringStartsWith('COM', $asset1Code);
        $this->assertStringStartsWith('COM', $asset2Code);
    }

    /** @test */
    public function asset_assignment_history_is_accessible()
    {
        $asset = Asset::first();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson("/api/v1/assets/{$asset->id}/history");

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data'
                ]);
    }

    /** @test */
    public function nonexistent_asset_returns_404()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets/999999');

        $response->assertStatus(404)
                ->assertJson([
                    'success' => false,
                    'message' => 'Resource not found'
                ]);
    }
}