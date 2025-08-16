<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create roles
        $this->createRoles();
        
        // Create test users
        $this->createTestUsers();
    }

    private function createRoles()
    {
        Role::create([
            'name' => 'superadmin',
            'display_name' => 'Super Administrator',
            'permissions' => ['users.create', 'users.read', 'users.update', 'users.delete'],
            'is_active' => true,
        ]);

        Role::create([
            'name' => 'admin',
            'display_name' => 'Administrator', 
            'permissions' => ['assets.create', 'assets.read', 'assets.update'],
            'is_active' => true,
        ]);

        Role::create([
            'name' => 'user',
            'display_name' => 'User',
            'permissions' => ['assets.read'],
            'is_active' => true,
        ]);
    }

    private function createTestUsers()
    {
        $adminRole = Role::where('name', 'admin')->first();
        $userRole = Role::where('name', 'user')->first();

        User::create([
            'name' => 'Test Admin',
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'employee_id' => 'AD001',
        ]);

        User::create([
            'name' => 'Test User',
            'email' => 'user@test.com',
            'password' => Hash::make('password123'),
            'role_id' => $userRole->id,
            'status' => 'active',
            'employee_id' => 'US001',
        ]);

        User::create([
            'name' => 'Inactive User',
            'email' => 'inactive@test.com',
            'password' => Hash::make('password123'),
            'role_id' => $userRole->id,
            'status' => 'inactive',
            'employee_id' => 'US002',
        ]);
    }

    /** @test */
    public function user_can_login_with_valid_credentials()
    {
        $response = $this->postJson('/api/v1/login', [
            'email' => 'admin@test.com',
            'password' => 'password123'
        ]);

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'email',
                            'role'
                        ],
                        'token',
                        'token_type'
                    ]
                ])
                ->assertJson([
                    'success' => true,
                    'message' => 'Login successful'
                ]);

        $this->assertNotNull($response->json('data.token'));
    }

    /** @test */
    public function user_cannot_login_with_invalid_email()
    {
        $response = $this->postJson('/api/v1/login', [
            'email' => 'nonexistent@test.com',
            'password' => 'password123'
        ]);

        $response->assertStatus(401)
                ->assertJson([
                    'success' => false,
                    'message' => 'Invalid credentials'
                ]);
    }

    /** @test */
    public function user_cannot_login_with_invalid_password()
    {
        $response = $this->postJson('/api/v1/login', [
            'email' => 'admin@test.com',
            'password' => 'wrongpassword'
        ]);

        $response->assertStatus(401)
                ->assertJson([
                    'success' => false,
                    'message' => 'Invalid credentials'
                ]);
    }

    /** @test */
    public function inactive_user_cannot_login()
    {
        $response = $this->postJson('/api/v1/login', [
            'email' => 'inactive@test.com',
            'password' => 'password123'
        ]);

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Account is not active'
                ]);
    }

    /** @test */
    public function login_validation_requires_email_and_password()
    {
        $response = $this->postJson('/api/v1/login', []);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['email', 'password']);
    }

    /** @test */
    public function login_validation_requires_valid_email_format()
    {
        $response = $this->postJson('/api/v1/login', [
            'email' => 'invalid-email',
            'password' => 'password123'
        ]);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['email']);
    }

    /** @test */
    public function authenticated_user_can_access_profile()
    {
        $user = User::where('email', 'admin@test.com')->first();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/profile');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'email',
                            'role'
                        ],
                        'permissions',
                        'active_assignments'
                    ]
                ])
                ->assertJson([
                    'success' => true,
                    'data' => [
                        'user' => [
                            'email' => 'admin@test.com'
                        ]
                    ]
                ]);
    }

    /** @test */
    public function unauthenticated_user_cannot_access_profile()
    {
        $response = $this->getJson('/api/v1/profile');

        $response->assertStatus(401)
                ->assertJson([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ]);
    }

    /** @test */
    public function user_can_logout_successfully()
    {
        $user = User::where('email', 'admin@test.com')->first();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/logout');

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Logout successful'
                ]);

        // Token should be invalid after logout
        $profileResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/profile');

        $profileResponse->assertStatus(401);
    }

    /** @test */
    public function user_can_update_profile()
    {
        $user = User::where('email', 'admin@test.com')->first();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->putJson('/api/v1/profile', [
            'name' => 'Updated Admin Name',
            'phone' => '+1234567890',
            'department' => 'Updated Department'
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Profile updated successfully',
                    'data' => [
                        'name' => 'Updated Admin Name',
                        'phone' => '+1234567890',
                        'department' => 'Updated Department'
                    ]
                ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Admin Name',
            'phone' => '+1234567890',
            'department' => 'Updated Department'
        ]);
    }

    /** @test */
    public function user_can_change_password()
    {
        $user = User::where('email', 'admin@test.com')->first();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/change-password', [
            'current_password' => 'password123',
            'new_password' => 'newpassword123',
            'new_password_confirmation' => 'newpassword123'
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Password changed successfully'
                ]);

        // Test login with new password
        $loginResponse = $this->postJson('/api/v1/login', [
            'email' => 'admin@test.com',
            'password' => 'newpassword123'
        ]);

        $loginResponse->assertStatus(200);
    }

    /** @test */
    public function user_cannot_change_password_with_wrong_current_password()
    {
        $user = User::where('email', 'admin@test.com')->first();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/change-password', [
            'current_password' => 'wrongpassword',
            'new_password' => 'newpassword123',
            'new_password_confirmation' => 'newpassword123'
        ]);

        $response->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => 'Current password is incorrect'
                ]);
    }

    /** @test */
    public function user_can_refresh_token()
    {
        $user = User::where('email', 'admin@test.com')->first();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->postJson('/api/v1/refresh-token');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'token',
                        'token_type'
                    ]
                ])
                ->assertJson([
                    'success' => true,
                    'message' => 'Token refreshed successfully'
                ]);

        $newToken = $response->json('data.token');
        $this->assertNotEquals($token, $newToken);

        // Old token should be invalid
        $oldTokenResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/profile');

        $oldTokenResponse->assertStatus(401);

        // New token should work
        $newTokenResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $newToken,
            'Accept' => 'application/json'
        ])->getJson('/api/v1/profile');

        $newTokenResponse->assertStatus(200);
    }

    /** @test */
    public function invalid_token_returns_unauthorized()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json'
        ])->getJson('/api/v1/profile');

        $response->assertStatus(401);
    }

    /** @test */
    public function user_last_login_is_updated_on_successful_login()
    {
        $user = User::where('email', 'admin@test.com')->first();
        $this->assertNull($user->last_login_at);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'admin@test.com',
            'password' => 'password123'
        ]);

        $response->assertStatus(200);

        $user->refresh();
        $this->assertNotNull($user->last_login_at);
    }
}