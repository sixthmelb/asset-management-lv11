<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Asset extends Model
{
    use HasFactory;

    protected $fillable = [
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

    protected $casts = [
        'specifications' => 'array',
        'purchase_price' => 'decimal:2',
        'purchase_date' => 'date',
    ];

    /**
     * Get all assignments for this asset
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    /**
     * Get current active assignment
     */
    public function currentAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class)
            ->where('status', 'active')
            ->latest();
    }

    /**
     * Check if asset is currently assigned
     */
    public function isAssigned(): bool
    {
        return $this->status === 'assigned' && $this->currentAssignment()->exists();
    }

    /**
     * Check if asset is available for assignment
     */
    public function isAvailable(): bool
    {
        return $this->status === 'available';
    }

    /**
     * Get assignment history
     */
    public function getAssignmentHistory()
    {
        return $this->assignments()
            ->with(['assignedTo', 'assignedBy'])
            ->orderBy('assigned_date', 'desc')
            ->get();
    }

    /**
     * Assign asset to user
     */
    public function assignTo(User $user, User $assignedBy, array $assignmentData = []): AssetAssignment
    {
        // Update asset status
        $this->update(['status' => 'assigned']);

        // Create assignment record
        return $this->assignments()->create([
            'assigned_to' => $user->id,
            'assigned_by' => $assignedBy->id,
            'assigned_date' => now()->toDateString(),
            'heavy_equipment_unit' => $assignmentData['heavy_equipment_unit'] ?? null,
            'assignment_notes' => $assignmentData['assignment_notes'] ?? null,
            'expected_return_date' => $assignmentData['expected_return_date'] ?? null,
            'status' => 'active',
        ]);
    }

    /**
     * Return asset from assignment
     */
    public function returnFromAssignment(array $returnData = []): bool
    {
        $assignment = $this->currentAssignment;
        
        if (!$assignment) {
            return false;
        }

        // Update assignment
        $assignment->update([
            'actual_return_date' => now()->toDateString(),
            'status' => 'returned',
            'return_notes' => $returnData['return_notes'] ?? null,
            'condition_notes' => $returnData['condition_notes'] ?? null,
        ]);

        // Update asset status
        $this->update(['status' => 'available']);

        return true;
    }

    /**
     * Generate unique asset code
     */
    public static function generateAssetCode(string $category): string
    {
        $prefix = strtoupper(substr($category, 0, 3));
        $lastAsset = static::where('asset_code', 'like', $prefix . '%')
            ->orderBy('asset_code', 'desc')
            ->first();

        if (!$lastAsset) {
            return $prefix . '001';
        }

        $lastNumber = (int) substr($lastAsset->asset_code, 3);
        return $prefix . str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);
    }
}