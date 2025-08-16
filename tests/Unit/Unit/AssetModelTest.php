<?php

namespace Tests\Unit;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AssetModelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create roles and users for testing
        $this->createTestData();
    }

    private function createTestData()
    {
        // Create roles
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrator',
            'permissions' => ['assets.create', 'assets.read'],
            'is_active' => true,
        ]);

        $userRole = Role::create([
            'name' => 'user', 
            'display_name' => 'User',
            'permissions' => ['assets.read'],
            'is_active' => true,
        ]);

        // Create users
        User::create([
            'name' => 'Admin User',
            'email' => 'admin@test.com',
            'password' => Hash::make('password'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'employee_id' => 'AD001',
        ]);

        User::create([
            'name' => 'Regular User',
            'email' => 'user@test.com', 
            'password' => Hash::make('password'),
            'role_id' => $userRole->id,
            'status' => 'active',
            'employee_id' => 'US001',
        ]);
    }

    /** @test */
    public function asset_can_be_created_with_required_fields()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'available'
        ]);

        $this->assertInstanceOf(Asset::class, $asset);
        $this->assertEquals('TEST001', $asset->asset_code);
        $this->assertEquals('Test Asset', $asset->name);
        $this->assertEquals('Test', $asset->category);
        $this->assertEquals('available', $asset->status);
    }

    /** @test */
    public function asset_has_correct_fillable_attributes()
    {
        $fillable = [
            'asset_code',
            'name',
            'description',
            'category',
            'status',
            'purchase_price',
            'purchase_date',
            'manufacturer',
            'model',
            'serial_number',
            'specifications',
        ];

        $asset = new Asset();
        $this->assertEquals($fillable, $asset->getFillable());
    }

    /** @test */
    public function asset_casts_attributes_correctly()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'available',
            'purchase_price' => '250.50',
            'purchase_date' => '2024-01-15',
            'specifications' => ['key' => 'value']
        ]);

        // Test decimal casting
        $this->assertIsFloat($asset->purchase_price);
        $this->assertEquals(250.50, $asset->purchase_price);

        // Test date casting
        $this->assertInstanceOf(\Carbon\Carbon::class, $asset->purchase_date);
        $this->assertEquals('2024-01-15', $asset->purchase_date->format('Y-m-d'));

        // Test array casting
        $this->assertIsArray($asset->specifications);
        $this->assertEquals(['key' => 'value'], $asset->specifications);
    }

    /** @test */
    public function asset_can_check_if_it_is_available()
    {
        $availableAsset = Asset::create([
            'asset_code' => 'AVAIL001',
            'name' => 'Available Asset',
            'category' => 'Test',
            'status' => 'available'
        ]);

        $assignedAsset = Asset::create([
            'asset_code' => 'ASSIGN001',
            'name' => 'Assigned Asset',
            'category' => 'Test',
            'status' => 'assigned'
        ]);

        $this->assertTrue($availableAsset->isAvailable());
        $this->assertFalse($assignedAsset->isAvailable());
    }

    /** @test */
    public function asset_can_check_if_it_is_assigned()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'assigned'
        ]);

        $admin = User::where('email', 'admin@test.com')->first();
        $user = User::where('email', 'user@test.com')->first();

        // Create an active assignment
        AssetAssignment::create([
            'asset_id' => $asset->id,
            'assigned_to' => $user->id,
            'assigned_by' => $admin->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active'
        ]);

        $this->assertTrue($asset->fresh()->isAssigned());
    }

    /** @test */
    public function asset_can_be_assigned_to_user()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'available'
        ]);

        $admin = User::where('email', 'admin@test.com')->first();
        $user = User::where('email', 'user@test.com')->first();

        $assignmentData = [
            'heavy_equipment_unit' => 'Excavator-01',
            'assignment_notes' => 'For field operations',
            'expected_return_date' => now()->addDays(30)->toDateString()
        ];

        $assignment = $asset->assignTo($user, $admin, $assignmentData);

        $this->assertInstanceOf(AssetAssignment::class, $assignment);
        $this->assertEquals($asset->id, $assignment->asset_id);
        $this->assertEquals($user->id, $assignment->assigned_to);
        $this->assertEquals($admin->id, $assignment->assigned_by);
        $this->assertEquals('active', $assignment->status);

        // Check asset status updated
        $this->assertEquals('assigned', $asset->fresh()->status);
    }

    /** @test */
    public function asset_cannot_be_assigned_if_not_available()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'maintenance'
        ]);

        $admin = User::where('email', 'admin@test.com')->first();
        $user = User::where('email', 'user@test.com')->first();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Asset is not available for assignment');

        $asset->assignTo($user, $admin);
    }

    /** @test */
    public function asset_can_be_returned_from_assignment()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'assigned'
        ]);

        $admin = User::where('email', 'admin@test.com')->first();
        $user = User::where('email', 'user@test.com')->first();

        // Create assignment
        $assignment = AssetAssignment::create([
            'asset_id' => $asset->id,
            'assigned_to' => $user->id,
            'assigned_by' => $admin->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active'
        ]);

        $returnData = [
            'return_notes' => 'Returned in good condition',
            'condition_notes' => 'Minor wear'
        ];

        $result = $asset->returnFromAssignment($returnData);

        $this->assertTrue($result);
        $this->assertEquals('returned', $assignment->fresh()->status);
        $this->assertEquals('available', $asset->fresh()->status);
        $this->assertNotNull($assignment->fresh()->actual_return_date);
    }

    /** @test */
    public function asset_code_generation_works_correctly()
    {
        // Test generation for new category
        $assetCode1 = Asset::generateAssetCode('Communication');
        $this->assertEquals('COM001', $assetCode1);

        // Create an asset with that code
        Asset::create([
            'asset_code' => 'COM001',
            'name' => 'First Asset',
            'category' => 'Communication',
            'status' => 'available'
        ]);

        // Generate next code in same category
        $assetCode2 = Asset::generateAssetCode('Communication');
        $this->assertEquals('COM002', $assetCode2);

        // Test different category
        $assetCode3 = Asset::generateAssetCode('Safety');
        $this->assertEquals('SAF001', $assetCode3);
    }

    /** @test */
    public function asset_has_assignments_relationship()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'available'
        ]);

        $admin = User::where('email', 'admin@test.com')->first();
        $user = User::where('email', 'user@test.com')->first();

        // Create multiple assignments
        AssetAssignment::create([
            'asset_id' => $asset->id,
            'assigned_to' => $user->id,
            'assigned_by' => $admin->id,
            'assigned_date' => now()->subDays(60)->toDateString(),
            'actual_return_date' => now()->subDays(30)->toDateString(),
            'status' => 'returned'
        ]);

        AssetAssignment::create([
            'asset_id' => $asset->id,
            'assigned_to' => $user->id,
            'assigned_by' => $admin->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active'
        ]);

        $assignments = $asset->assignments;
        $this->assertCount(2, $assignments);
        $this->assertInstanceOf(AssetAssignment::class, $assignments->first());
    }

    /** @test */
    public function asset_has_current_assignment_relationship()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'assigned'
        ]);

        $admin = User::where('email', 'admin@test.com')->first();
        $user = User::where('email', 'user@test.com')->first();

        // Create old assignment
        AssetAssignment::create([
            'asset_id' => $asset->id,
            'assigned_to' => $user->id,
            'assigned_by' => $admin->id,
            'assigned_date' => now()->subDays(60)->toDateString(),
            'actual_return_date' => now()->subDays(30)->toDateString(),
            'status' => 'returned'
        ]);

        // Create current assignment
        $currentAssignment = AssetAssignment::create([
            'asset_id' => $asset->id,
            'assigned_to' => $user->id,
            'assigned_by' => $admin->id,
            'assigned_date' => now()->toDateString(),
            'status' => 'active'
        ]);

        $current = $asset->currentAssignment;
        $this->assertInstanceOf(AssetAssignment::class, $current);
        $this->assertEquals($currentAssignment->id, $current->id);
        $this->assertEquals('active', $current->status);
    }

    /** @test */
    public function asset_can_get_assignment_history()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'available'
        ]);

        $admin = User::where('email', 'admin@test.com')->first();
        $user = User::where('email', 'user@test.com')->first();

        // Create assignments with different dates
        AssetAssignment::create([
            'asset_id' => $asset->id,
            'assigned_to' => $user->id,
            'assigned_by' => $admin->id,
            'assigned_date' => now()->subDays(60)->toDateString(),
            'status' => 'returned'
        ]);

        AssetAssignment::create([
            'asset_id' => $asset->id,
            'assigned_to' => $user->id,
            'assigned_by' => $admin->id,
            'assigned_date' => now()->subDays(30)->toDateString(),
            'status' => 'returned'
        ]);

        $history = $asset->getAssignmentHistory();
        
        $this->assertCount(2, $history);
        
        // Check they're ordered by assigned_date descending
        $dates = $history->pluck('assigned_date')->toArray();
        $this->assertTrue($dates[0] > $dates[1]);
    }

    /** @test */
    public function asset_specifications_can_store_json_data()
    {
        $specifications = [
            'frequency' => 'VHF/UHF',
            'channels' => 16,
            'battery_life' => '12 hours',
            'waterproof' => true,
            'dimensions' => [
                'height' => '120mm',
                'width' => '60mm',
                'depth' => '35mm'
            ]
        ];

        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'available',
            'specifications' => $specifications
        ]);

        $this->assertEquals($specifications, $asset->specifications);
        $this->assertEquals('VHF/UHF', $asset->specifications['frequency']);
        $this->assertEquals(16, $asset->specifications['channels']);
        $this->assertTrue($asset->specifications['waterproof']);
        $this->assertIsArray($asset->specifications['dimensions']);
    }

    /** @test */
    public function asset_can_handle_null_optional_fields()
    {
        $asset = Asset::create([
            'asset_code' => 'TEST001',
            'name' => 'Test Asset',
            'category' => 'Test',
            'status' => 'available'
        ]);

        $this->assertNull($asset->description);
        $this->assertNull($asset->purchase_price);
        $this->assertNull($asset->purchase_date);
        $this->assertNull($asset->manufacturer);
        $this->assertNull($asset->model);
        $this->assertNull($asset->serial_number);
        $this->assertNull($asset->specifications);
    }

    /** @test */
    public function asset_code_must_be_unique()
    {
        Asset::create([
            'asset_code' => 'UNIQUE001',
            'name' => 'First Asset',
            'category' => 'Test',
            'status' => 'available'
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        Asset::create([
            'asset_code' => 'UNIQUE001',
            'name' => 'Second Asset',
            'category' => 'Test',
            'status' => 'available'
        ]);
    }
}