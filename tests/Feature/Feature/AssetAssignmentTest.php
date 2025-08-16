<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use App\Models\Asset;
use App\Models\AssetAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Carbon\Carbon;

class AssetAssignmentTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected $adminUser;
    protected $regularUser;
    protected $adminToken;
    protected $userToken;
    protected $testAsset;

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
                'assignments.create', 'assignments.read', 'assignments.update', 'assignments.delete',
                'assets.create', 'assets.read', 'assets.update'
            ],
            'is_active' => true,
        ]);

        Role::create([
            'name' => 'user',
            'display_name' => 'User',
            'permissions' => ['assignments.read'],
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
        $this->testAsset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Radio',
            'description' => 'Test radio for assignments',
            'category' => 'Communication',
            'status' => 'available',
            'manufacturer' => 'Motorola',
            'model' => 'GP340',
            'purchase_price' => 250.00,
        ]);

        Asset::create([
            'asset_code' => 'TEST002',
            'name' => 'Test Helmet',
            'description' => 'Test safety helmet',
            'category' => 'Safety',
            'status' => 'assigned',
            'manufacturer' => '3M',
            'model' => 'H-700',
            'purchase_price' => 45.00,
        ]);
    }

    /** @test */
    public function admin_can_list_all_assignments()
    {
        // Create test assignments
        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
            'heavy_equipment_unit' => 'Unit-001'
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assignments');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'data' => [
                            '*' => [
                                'id',
                                'asset',
                                'assigned_to',
                                'assigned_by',
                                'assigned_date',
                                'status',
                                'heavy_equipment_unit'
                            ]
                        ],
                        'current_page',
                        'per_page',
                        'total'
                    ]
                ])
                ->assertJson(['success' => true]);
    }

    /** @test */
    public function admin_can_assign_asset_to_user()
    {
        $assignmentData = [
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'heavy_equipment_unit' => 'Excavator-001',
            'assignment_notes' => 'Radio for field operations',
            'expected_return_date' => now()->addDays(30)->toDateString()
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assignments', $assignmentData);

        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'asset_id',
                        'assigned_to',
                        'assigned_by',
                        'heavy_equipment_unit',
                        'assigned_date',
                        'status'
                    ]
                ])
                ->assertJson([
                    'success' => true,
                    'message' => 'Asset assigned successfully'
                ]);

        // Verify database records
        $this->assertDatabaseHas('asset_assignments', [
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'status' => 'active'
        ]);

        // Verify asset status updated
        $this->assertDatabaseHas('assets', [
            'id' => $this->testAsset->id,
            'status' => 'assigned'
        ]);
    }

    /** @test */
    public function regular_user_cannot_assign_assets()
    {
        $assignmentData = [
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->userToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assignments', $assignmentData);

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Insufficient permissions'
                ]);
    }

    /** @test */
    public function assignment_validation_requires_asset_and_user()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assignments', []);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['asset_id', 'assigned_to']);
    }

    /** @test */
    public function cannot_assign_unavailable_asset()
    {
        // Set asset to maintenance status
        $this->testAsset->update(['status' => 'maintenance']);

        $assignmentData = [
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assignments', $assignmentData);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['asset_id']);
    }

    /** @test */
    public function cannot_assign_asset_to_inactive_user()
    {
        // Set user to inactive
        $this->regularUser->update(['status' => 'inactive']);

        $assignmentData = [
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assignments', $assignmentData);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['assigned_to']);
    }

    /** @test */
    public function admin_can_return_assigned_asset()
    {
        // Create active assignment
        $assignment = AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        // Update asset status
        $this->testAsset->update(['status' => 'assigned']);

        $returnData = [
            'return_notes' => 'Asset returned in good condition',
            'condition_notes' => 'Minor wear, fully functional',
            'new_status' => 'available'
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson("/api/v1/assignments/{$assignment->id}/return", $returnData);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Asset returned successfully'
                ]);

        // Verify assignment updated
        $this->assertDatabaseHas('asset_assignments', [
            'id' => $assignment->id,
            'status' => 'returned',
            'return_notes' => 'Asset returned in good condition'
        ]);

        // Verify asset status updated
        $this->assertDatabaseHas('assets', [
            'id' => $this->testAsset->id,
            'status' => 'available'
        ]);
    }

    /** @test */
    public function cannot_return_inactive_assignment()
    {
        // Create returned assignment
        $assignment = AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->subDays(10)->toDateString(),
            'actual_return_date' => now()->subDays(1)->toDateString(),
            'status' => 'returned',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson("/api/v1/assignments/{$assignment->id}/return", [
            'return_notes' => 'Trying to return again'
        ]);

        $response->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => 'Assignment is not active'
                ]);
    }

    /** @test */
    public function admin_can_mark_assignment_as_lost()
    {
        // Create active assignment
        $assignment = AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->testAsset->update(['status' => 'assigned']);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson("/api/v1/assignments/{$assignment->id}/lost", [
            'notes' => 'Asset lost during field operations'
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Asset marked as lost'
                ]);

        // Verify assignment marked as lost
        $this->assertDatabaseHas('asset_assignments', [
            'id' => $assignment->id,
            'status' => 'lost'
        ]);

        // Verify asset status updated
        $this->assertDatabaseHas('assets', [
            'id' => $this->testAsset->id,
            'status' => 'lost'
        ]);
    }

    /** @test */
    public function admin_can_mark_assignment_as_damaged()
    {
        // Create active assignment
        $assignment = AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->testAsset->update(['status' => 'assigned']);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson("/api/v1/assignments/{$assignment->id}/damaged", [
            'notes' => 'Asset damaged due to equipment malfunction'
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Asset marked as damaged'
                ]);

        // Verify assignment marked as damaged
        $this->assertDatabaseHas('asset_assignments', [
            'id' => $assignment->id,
            'status' => 'damaged'
        ]);

        // Verify asset status updated
        $this->assertDatabaseHas('assets', [
            'id' => $this->testAsset->id,
            'status' => 'damaged'
        ]);
    }

    /** @test */
    public function can_filter_assignments_by_status()
    {
        // Create assignments with different statuses
        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->subDays(10)->toDateString(),
            'actual_return_date' => now()->subDays(1)->toDateString(),
            'status' => 'returned',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assignments?status=active');

        $response->assertStatus(200);
        
        $assignments = $response->json('data.data');
        foreach ($assignments as $assignment) {
            $this->assertEquals('active', $assignment['status']);
        }
    }

    /** @test */
    public function can_get_overdue_assignments()
    {
        // Create overdue assignment
        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->subDays(30)->toDateString(),
            'expected_return_date' => now()->subDays(5)->toDateString(),
            'status' => 'active',
        ]);

        // Create non-overdue assignment
        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'expected_return_date' => now()->addDays(5)->toDateString(),
            'status' => 'active',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assignments/overdue');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        '*' => [
                            'id',
                            'asset',
                            'assigned_to',
                            'expected_return_date',
                            'is_overdue'
                        ]
                    ]
                ]);

        $overdue = $response->json('data');
        $this->assertCount(1, $overdue);
        $this->assertTrue($overdue[0]['is_overdue']);
    }

    /** @test */
    public function can_get_assignment_statistics()
    {
        // Create various assignments for statistics
        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->subDays(10)->toDateString(),
            'actual_return_date' => now()->subDays(1)->toDateString(),
            'status' => 'returned',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assignments/statistics');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'total_assignments',
                        'active_assignments',
                        'overdue_assignments',
                        'returned_assignments',
                        'lost_assignments',
                        'damaged_assignments',
                        'by_equipment_unit',
                        'recent_assignments'
                    ]
                ]);

        $stats = $response->json('data');
        $this->assertEquals(2, $stats['total_assignments']);
        $this->assertEquals(1, $stats['active_assignments']);
        $this->assertEquals(1, $stats['returned_assignments']);
    }

    /** @test */
    public function admin_can_update_assignment_details()
    {
        $assignment = AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
            'heavy_equipment_unit' => 'Original-Unit',
        ]);

        $updateData = [
            'heavy_equipment_unit' => 'Updated-Unit-001',
            'assignment_notes' => 'Updated assignment notes',
            'expected_return_date' => now()->addDays(15)->toDateString()
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->putJson("/api/v1/assignments/{$assignment->id}", $updateData);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Assignment updated successfully'
                ]);

        $this->assertDatabaseHas('asset_assignments', [
            'id' => $assignment->id,
            'heavy_equipment_unit' => 'Updated-Unit-001',
            'assignment_notes' => 'Updated assignment notes'
        ]);
    }

    /** @test */
    public function assignment_duration_is_calculated_correctly()
    {
        $assignment = AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->subDays(10)->toDateString(),
            'actual_return_date' => now()->subDays(3)->toDateString(),
            'status' => 'returned',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson("/api/v1/assignments/{$assignment->id}");

        $response->assertStatus(200);
        
        $assignmentData = $response->json('data');
        $this->assertEquals(7, $assignmentData['assignment_duration']); // 10 - 3 = 7 days
    }

    /** @test */
    public function can_filter_assignments_by_user()
    {
        // Create another user
        $userRole = Role::where('name', 'user')->first();
        $anotherUser = User::create([
            'name' => 'Another User',
            'email' => 'another@test.com',
            'password' => Hash::make('password123'),
            'role_id' => $userRole->id,
            'status' => 'active',
            'employee_id' => 'US002',
        ]);

        // Create assignments for different users
        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $this->regularUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        AssetAssignment::create([
            'asset_id' => $this->testAsset->id,
            'assigned_to' => $anotherUser->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson("/api/v1/assignments?assigned_to={$this->regularUser->id}");

        $response->assertStatus(200);
        
        $assignments = $response->json('data.data');
        foreach ($assignments as $assignment) {
            $this->assertEquals($this->regularUser->id, $assignment['assigned_to']['id']);
        }
    }

    /** @test */
    public function nonexistent_assignment_returns_404()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assignments/999999');

        $response->assertStatus(404)
                ->assertJson([
                    'success' => false,
                    'message' => 'Resource not found'
                ]);
    }

    /** @test */
    public function assignment_notes_validation()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/assignments/1/lost', []);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['notes']);
    }
}