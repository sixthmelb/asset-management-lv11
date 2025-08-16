<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AssetManagementService
{
    /**
     * Get asset statistics
     */
    public function getAssetStatistics(): array
    {
        return [
            'total_assets' => Asset::count(),
            'available_assets' => Asset::where('status', 'available')->count(),
            'assigned_assets' => Asset::where('status', 'assigned')->count(),
            'maintenance_assets' => Asset::where('status', 'maintenance')->count(),
            'damaged_assets' => Asset::where('status', 'damaged')->count(),
            'total_value' => Asset::sum('purchase_price'),
            'by_category' => Asset::selectRaw('category, COUNT(*) as count, SUM(purchase_price) as total_value')
                ->groupBy('category')
                ->get(),
            'by_status' => Asset::selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->get(),
            'recent_additions' => Asset::latest()
                ->limit(5)
                ->get(['id', 'asset_code', 'name', 'category', 'status', 'created_at']),
        ];
    }

    /**
     * Get assignment statistics
     */
    public function getAssignmentStatistics(): array
    {
        return [
            'total_assignments' => AssetAssignment::count(),
            'active_assignments' => AssetAssignment::where('status', 'active')->count(),
            'overdue_assignments' => AssetAssignment::overdue()->count(),
            'returned_assignments' => AssetAssignment::where('status', 'returned')->count(),
            'lost_assignments' => AssetAssignment::where('status', 'lost')->count(),
            'damaged_assignments' => AssetAssignment::where('status', 'damaged')->count(),
            'average_assignment_duration' => $this->getAverageAssignmentDuration(),
            'by_equipment_unit' => AssetAssignment::selectRaw('heavy_equipment_unit, COUNT(*) as count')
                ->whereNotNull('heavy_equipment_unit')
                ->groupBy('heavy_equipment_unit')
                ->orderBy('count', 'desc')
                ->get(),
            'by_month' => AssetAssignment::selectRaw('DATE_FORMAT(assigned_date, "%Y-%m") as month, COUNT(*) as count')
                ->groupBy('month')
                ->orderBy('month', 'desc')
                ->limit(12)
                ->get(),
            'recent_assignments' => AssetAssignment::with(['asset', 'assignedTo'])
                ->latest()
                ->limit(5)
                ->get(),
        ];
    }

    /**
     * Get user statistics
     */
    public function getUserStatistics(): array
    {
        return [
            'total_users' => User::count(),
            'active_users' => User::where('status', 'active')->count(),
            'inactive_users' => User::where('status', 'inactive')->count(),
            'suspended_users' => User::where('status', 'suspended')->count(),
            'users_with_assignments' => User::whereHas('assetAssignments', function ($query) {
                $query->where('status', 'active');
            })->count(),
            'by_department' => User::selectRaw('department, COUNT(*) as count')
                ->whereNotNull('department')
                ->groupBy('department')
                ->get(),
            'recent_logins' => User::whereNotNull('last_login_at')
                ->orderBy('last_login_at', 'desc')
                ->limit(10)
                ->get(['id', 'name', 'email', 'last_login_at']),
        ];
    }

    /**
     * Get comprehensive dashboard statistics
     */
    public function getDashboardStatistics(): array
    {
        return [
            'assets' => $this->getAssetStatistics(),
            'assignments' => $this->getAssignmentStatistics(),
            'users' => $this->getUserStatistics(),
            'alerts' => $this->getSystemAlerts(),
        ];
    }

    /**
     * Get system alerts
     */
    public function getSystemAlerts(): array
    {
        return [
            'overdue_assignments' => AssetAssignment::overdue()
                ->with(['asset', 'assignedTo'])
                ->get()
                ->map(fn($assignment) => [
                    'id' => $assignment->id,
                    'asset_name' => $assignment->asset->name,
                    'assigned_to' => $assignment->assignedTo->name,
                    'expected_return_date' => $assignment->expected_return_date->format('Y-m-d'),
                    'days_overdue' => abs($assignment->getDaysUntilReturn()),
                ]),
            'assets_needing_maintenance' => Asset::where('status', 'maintenance')->count(),
            'damaged_assets' => Asset::where('status', 'damaged')->count(),
            'inactive_users' => User::where('status', 'inactive')->count(),
            'assignments_due_soon' => AssetAssignment::active()
                ->whereNotNull('expected_return_date')
                ->where('expected_return_date', '<=', now()->addDays(7))
                ->where('expected_return_date', '>', now())
                ->with(['asset', 'assignedTo'])
                ->get()
                ->map(fn($assignment) => [
                    'id' => $assignment->id,
                    'asset_name' => $assignment->asset->name,
                    'assigned_to' => $assignment->assignedTo->name,
                    'expected_return_date' => $assignment->expected_return_date->format('Y-m-d'),
                    'days_until_return' => $assignment->getDaysUntilReturn(),
                ]),
        ];
    }

    /**
     * Assign asset to user
     */
    public function assignAsset(
        Asset $asset,
        User $assignedTo,
        User $assignedBy,
        array $assignmentData = []
    ): AssetAssignment {
        return DB::transaction(function () use ($asset, $assignedTo, $assignedBy, $assignmentData) {
            // Validate asset is available
            if (!$asset->isAvailable()) {
                throw new \Exception('Asset is not available for assignment');
            }

            // Validate user is active
            if ($assignedTo->status !== 'active') {
                throw new \Exception('Cannot assign asset to inactive user');
            }

            // Create assignment
            $assignment = $asset->assignTo($assignedTo, $assignedBy, $assignmentData);

            return $assignment;
        });
    }

    /**
     * Return asset from assignment
     */
    public function returnAsset(AssetAssignment $assignment, array $returnData = []): bool
    {
        return DB::transaction(function () use ($assignment, $returnData) {
            if (!$assignment->isActive()) {
                throw new \Exception('Assignment is not active');
            }

            return $assignment->asset->returnFromAssignment($returnData);
        });
    }

    /**
     * Get assets due for maintenance
     */
    public function getAssetsDueForMaintenance(): Collection
    {
        // This is a simplified example - in real implementation, you might have
        // maintenance schedules based on usage, time, or other criteria
        return Asset::where('status', 'maintenance')
            ->orWhere(function ($query) {
                $query->where('purchase_date', '<', now()->subYears(2))
                      ->where('status', 'available');
            })
            ->with('currentAssignment')
            ->get();
    }

    /**
     * Generate asset report
     */
    public function generateAssetReport(array $filters = []): array
    {
        $query = Asset::with(['currentAssignment.assignedTo', 'assignments']);

        // Apply filters
        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to']);
        }

        $assets = $query->get();

        return [
            'summary' => [
                'total_count' => $assets->count(),
                'total_value' => $assets->sum('purchase_price'),
                'by_status' => $assets->groupBy('status')->map->count(),
                'by_category' => $assets->groupBy('category')->map->count(),
            ],
            'assets' => $assets,
            'generated_at' => now(),
            'filters_applied' => $filters,
        ];
    }

    /**
     * Get average assignment duration
     */
    private function getAverageAssignmentDuration(): float
    {
        $completedAssignments = AssetAssignment::where('status', 'returned')
            ->whereNotNull('actual_return_date')
            ->get();

        if ($completedAssignments->isEmpty()) {
            return 0;
        }

        $totalDays = $completedAssignments->sum(function ($assignment) {
            return $assignment->assigned_date->diffInDays($assignment->actual_return_date);
        });

        return round($totalDays / $completedAssignments->count(), 2);
    }

    /**
     * Search assets with advanced filters
     */
    public function searchAssets(array $criteria, int $perPage = 15): LengthAwarePaginator
    {
        $query = Asset::with(['currentAssignment.assignedTo']);

        // Basic search
        if (!empty($criteria['query'])) {
            $search = $criteria['query'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('asset_code', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('manufacturer', 'like', "%{$search}%")
                  ->orWhere('model', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%");
            });
        }

        // Filter by category
        if (!empty($criteria['category'])) {
            $query->where('category', $criteria['category']);
        }

        // Filter by status
        if (!empty($criteria['status'])) {
            $query->where('status', $criteria['status']);
        }

        // Filter by manufacturer
        if (!empty($criteria['manufacturer'])) {
            $query->where('manufacturer', 'like', "%{$criteria['manufacturer']}%");
        }

        // Price range
        if (!empty($criteria['price_min'])) {
            $query->where('purchase_price', '>=', $criteria['price_min']);
        }

        if (!empty($criteria['price_max'])) {
            $query->where('purchase_price', '<=', $criteria['price_max']);
        }

        // Date range
        if (!empty($criteria['purchase_date_from'])) {
            $query->where('purchase_date', '>=', $criteria['purchase_date_from']);
        }

        if (!empty($criteria['purchase_date_to'])) {
            $query->where('purchase_date', '<=', $criteria['purchase_date_to']);
        }

        // Sort options
        $sortField = $criteria['sort_by'] ?? 'created_at';
        $sortOrder = $criteria['sort_order'] ?? 'desc';
        $query->orderBy($sortField, $sortOrder);

        return $query->paginate($perPage);
    }
}