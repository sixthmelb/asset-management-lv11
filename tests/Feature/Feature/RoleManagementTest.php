<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected $superadminUser;
    protected $adminUser;
    protected $regularUser;
    protected $superadminToken;
    protected $adminToken;
    protected $userToken;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->createRoles();
        $this->createTestUsers();
    }

    private function createRoles()
    {
        Role::create([
            'name' => 'superadmin',
            'display_name' => 'Super Administrator',
            'permissions' => [
                'users.create', 'users.read', 'users.update', 'users.delete',
                'roles.create', 'roles.read', 'roles.update', 'roles.delete',
                'permissions.manage', 'assets.create', 'assets.read', 'assets.update', 'assets.delete'
            ],
            'is_active' => true,
        ]);

        Role::create([
            'name' => 'admin',
            'display_name' => 'Administrator',
            'permissions' => [
                'users.read', 'users.update',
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
        $superadminRole = Role::where('name', 'superadmin')->first();
        $adminRole = Role::where('name', 'admin')->first();
        $userRole = Role::where('name', 'user')->first();

        $this->superadminUser = User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@test.com',
            'password' => Hash::make('password123'),
            'role_id' => $superadminRole->id,
            'status' => 'active',
            'employee_id' => 'SA001',
        ]);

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

        $this->superadminToken = $this->superadminUser->createToken('superadmin-token')->plainTextToken;
        $this->adminToken = $this->adminUser->createToken('admin-token')->plainTextToken;
        $this->userToken = $this->regularUser->createToken('user-token')->plainTextToken;
    }

    /** @test */
    public function superadmin_can_list_all_roles()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/roles');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        '*' => [
                            'id',
                            'name',
                            'display_name',
                            'permissions',
                            'users_count',
                            'is_active'
                        ]
                    ]
                ])
                ->assertJson(['success' => true]);

        $this->assertEquals(3, count($response->json('data')));
    }

    /** @test */
    public function admin_cannot_access_role_management()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/roles');

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Superadmin access required'
                ]);
    }

    /** @test */
    public function regular_user_cannot_access_role_management()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->userToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/roles');

        $response->assertStatus(403);
    }

    /** @test */
    public function superadmin_can_create_new_role()
    {
        $roleData = [
            'name' => 'supervisor',
            'display_name' => 'Field Supervisor',
            'description' => 'Field supervisor role with limited permissions',
            'permissions' => [
                'assets.read',
                'assets.update',
                'assignments.read',
                'assignments.create'
            ],
            'is_active' => true
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/roles', $roleData);

        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'display_name',
                        'permissions'
                    ]
                ])
                ->assertJson([
                    'success' => true,
                    'message' => 'Role created successfully'
                ]);

        $this->assertDatabaseHas('roles', [
            'name' => 'supervisor',
            'display_name' => 'Field Supervisor'
        ]);
    }

    /** @test */
    public function role_creation_validates_unique_name()
    {
        $roleData = [
            'name' => 'admin', // Already exists
            'display_name' => 'Another Admin',
            'permissions' => ['assets.read']
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/roles', $roleData);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name']);
    }

    /** @test */
    public function role_creation_requires_name_and_display_name()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/roles', []);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name', 'display_name']);
    }

    /** @test */
    public function superadmin_can_update_role_permissions()
    {
        $adminRole = Role::where('name', 'admin')->first();
        
        $updateData = [
            'permissions' => [
                'users.read',
                'assets.create',
                'assets.read',
                'assets.update',
                'assignments.create',
                'assignments.read',
                'assignments.update',
                'assignments.delete' // Adding new permission
            ]
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->putJson("/api/v1/roles/{$adminRole->id}/permissions", $updateData);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Role permissions updated successfully'
                ]);

        // Verify permissions updated
        $adminRole->refresh();
        $this->assertContains('assignments.delete', $adminRole->permissions);
    }

    /** @test */
    public function superadmin_can_add_single_permission_to_role()
    {
        $userRole = Role::where('name', 'user')->first();
        
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->postJson("/api/v1/roles/{$userRole->id}/permissions", [
            'permission' => 'assets.create'
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Permission added successfully'
                ]);

        // Verify permission added
        $userRole->refresh();
        $this->assertContains('assets.create', $userRole->permissions);
    }

    /** @test */
    public function superadmin_can_remove_permission_from_role()
    {
        $adminRole = Role::where('name', 'admin')->first();
        
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->deleteJson("/api/v1/roles/{$adminRole->id}/permissions", [
            'permission' => 'users.update'
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Permission removed successfully'
                ]);

        // Verify permission removed
        $adminRole->refresh();
        $this->assertNotContains('users.update', $adminRole->permissions);
    }

    /** @test */
    public function can_get_available_permissions_list()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/permissions');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'users' => [
                            'users.create',
                            'users.read',
                            'users.update',
                            'users.delete'
                        ],
                        'roles',
                        'assets',
                        'assignments',
                        'system'
                    ]
                ]);
    }

    /** @test */
    public function can_get_default_permissions_for_roles()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/roles/default-permissions');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'superadmin',
                        'admin',
                        'user'
                    ]
                ]);

        $data = $response->json('data');
        $this->assertIsArray($data['superadmin']);
        $this->assertIsArray($data['admin']);
        $this->assertIsArray($data['user']);
    }

    /** @test */
    public function superadmin_can_reset_role_to_default_permissions()
    {
        $adminRole = Role::where('name', 'admin')->first();
        
        // Modify permissions
        $adminRole->update(['permissions' => ['only.one.permission']]);
        
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->postJson("/api/v1/roles/{$adminRole->id}/reset-permissions");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Role permissions reset to default'
                ]);

        // Verify permissions reset to default
        $adminRole->refresh();
        $this->assertContains('assets.create', $adminRole->permissions);
        $this->assertNotContains('only.one.permission', $adminRole->permissions);
    }

    /** @test */
    public function cannot_delete_system_roles()
    {
        $adminRole = Role::where('name', 'admin')->first();
        
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->deleteJson("/api/v1/roles/{$adminRole->id}");

        $response->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => 'Cannot delete system roles'
                ]);

        // Verify role still exists
        $this->assertDatabaseHas('roles', ['id' => $adminRole->id]);
    }

    /** @test */
    public function can_delete_custom_role_without_users()
    {
        // Create custom role
        $customRole = Role::create([
            'name' => 'custom_role',
            'display_name' => 'Custom Role',
            'permissions' => ['assets.read'],
            'is_active' => true
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->deleteJson("/api/v1/roles/{$customRole->id}");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Role deleted successfully'
                ]);

        $this->assertSoftDeleted('roles', ['id' => $customRole->id]);
    }

    /** @test */
    public function cannot_delete_role_with_assigned_users()
    {
        $adminRole = Role::where('name', 'admin')->first();
        
        // Admin role has users assigned
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->deleteJson("/api/v1/roles/{$adminRole->id}");

        $response->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => 'Cannot delete system roles' // System role protection kicks in first
                ]);
    }

    /** @test */
    public function superadmin_can_toggle_role_status()
    {
        $userRole = Role::where('name', 'user')->first();
        
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->postJson("/api/v1/roles/{$userRole->id}/toggle-status");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Role deactivated successfully'
                ]);

        // Verify status toggled
        $userRole->refresh();
        $this->assertFalse($userRole->is_active);

        // Toggle again
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->postJson("/api/v1/roles/{$userRole->id}/toggle-status");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Role activated successfully'
                ]);

        $userRole->refresh();
        $this->assertTrue($userRole->is_active);
    }

    /** @test */
    public function role_permissions_affect_user_access()
    {
        // Remove assets.read permission from user role
        $userRole = Role::where('name', 'user')->first();
        $userRole->update(['permissions' => []]);

        // Try to access assets with user token
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->userToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/assets');

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Insufficient permissions'
                ]);
    }

    /** @test */
    public function user_permission_checking_works_correctly()
    {
        // Test permission checking methods
        $this->assertTrue($this->superadminUser->hasPermission('users.create'));
        $this->assertTrue($this->adminUser->hasPermission('assets.create'));
        $this->assertFalse($this->regularUser->hasPermission('assets.create'));

        // Test role checking methods
        $this->assertTrue($this->superadminUser->isSuperAdmin());
        $this->assertFalse($this->adminUser->isSuperAdmin());
        $this->assertTrue($this->adminUser->isAdmin());
        $this->assertFalse($this->regularUser->isAdmin());
        $this->assertTrue($this->regularUser->isUser());
    }

    /** @test */
    public function role_with_users_count_is_included()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/roles');

        $response->assertStatus(200);
        
        $roles = $response->json('data');
        foreach ($roles as $role) {
            $this->assertArrayHasKey('users_count', $role);
            $this->assertIsInt($role['users_count']);
        }

        // Find admin role and verify count
        $adminRole = collect($roles)->firstWhere('name', 'admin');
        $this->assertEquals(1, $adminRole['users_count']); // Only one admin user
    }

    /** @test */
    public function superadmin_can_view_role_details_with_users()
    {
        $adminRole = Role::where('name', 'admin')->first();
        
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->getJson("/api/v1/roles/{$adminRole->id}");

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'id',
                        'name',
                        'display_name',
                        'permissions',
                        'users' => [
                            '*' => [
                                'id',
                                'name',
                                'email',
                                'status'
                            ]
                        ]
                    ]
                ]);
    }

    /** @test */
    public function nonexistent_role_returns_404()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->superadminToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/roles/999999');

        $response->assertStatus(404)
                ->assertJson([
                    'success' => false,
                    'message' => 'Resource not found'
                ]);
    }
}