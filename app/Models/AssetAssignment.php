<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'asset_id',
        'assigned_to',
        'assigned_by',
        'heavy_equipment_unit',
        'assignment_notes',
        'assigned_date',
        'expected_return_date',
        'actual_return_date',
        'status',
        'return_notes',
        'condition_notes',
    ];

    protected $casts = [
        'assigned_date' => 'date',
        'expected_return_date' => 'date',
        'actual_return_date' => 'date',
    ];

    /**
     * Get the asset being assigned
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * Get the user who received the assignment
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Get the user who created the assignment
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /**
     * Check if assignment is active
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Check if assignment is overdue
     */
    public function isOverdue(): bool
    {
        return $this->isActive() && 
               $this->expected_return_date && 
               $this->expected_return_date->isPast();
    }

    /**
     * Get days until return
     */
    public function getDaysUntilReturn(): ?int
    {
        if (!$this->expected_return_date || !$this->isActive()) {
            return null;
        }

        return now()->diffInDays($this->expected_return_date, false);
    }

    /**
     * Get assignment duration in days
     */
    public function getAssignmentDuration(): int
    {
        $endDate = $this->actual_return_date ?? now();
        return $this->assigned_date->diffInDays($endDate);
    }

    /**
     * Mark assignment as lost
     */
    public function markAsLost(string $notes = null): void
    {
        $this->update([
            'status' => 'lost',
            'return_notes' => $notes,
            'actual_return_date' => now()->toDateString(),
        ]);

        // Update asset status
        $this->asset->update(['status' => 'lost']);
    }

    /**
     * Mark assignment as damaged
     */
    public function markAsDamaged(string $notes = null): void
    {
        $this->update([
            'status' => 'damaged',
            'condition_notes' => $notes,
            'actual_return_date' => now()->toDateString(),
        ]);

        // Update asset status
        $this->asset->update(['status' => 'damaged']);
    }

    /**
     * Scope for active assignments
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for overdue assignments
     */
    public function scopeOverdue($query)
    {
        return $query->active()
            ->whereNotNull('expected_return_date')
            ->where('expected_return_date', '<', now()->toDateString());
    }
}