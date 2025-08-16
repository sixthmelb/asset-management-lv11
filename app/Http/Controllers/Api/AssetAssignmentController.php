<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class AssetAssignmentController extends Controller
{
    /**
     * Display a listing of asset assignments
     */
    public function index(Request $request): JsonResponse
    {
        $query = AssetAssignment::with(['asset', 'assignedTo', 'assignedBy']);

        // Apply filters
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('assigned_to')) {
            $query->where('assigned_to', $request->assigned_to);
        }

        if ($request->has('heavy_equipment_unit')) {
            $query->where('heavy_equipment_unit', 'like', '%' . $request->heavy_equipment_unit . '%');
        }

        if ($request->has('overdue')) {
            $query->overdue();
        }

        // Date range filter
        if ($request->has('date_from')) {
            $query->where('assigned_date', '>=', $request->date_from);
        }

        if ($request->has('date_to')) {
            $query->where('assigned_date', '<=', $request->date_to);
        }

        // Pagination
        $perPage = $request->get('per_page', 15);
        $assignments = $query->orderBy('assigned_date', 'desc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $assignments,
        ]);
    }

    /**
     * Assign asset to user
     */
    public function assign(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'asset_id' => 'required|exists:assets,id',
            'assigned_to' => 'required|exists:users,id',
            'heavy_equipment_unit' => 'nullable|string|max:255',
            'assignment_notes' => 'nullable|string',
            'expected_return_date' => 'nullable|date|after:today',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $asset = Asset::findOrFail($request->asset_id);
        $assignedTo = User::findOrFail($request->assigned_to);
        $assignedBy = $request->user();

        // Check if asset is available
        if (!$asset->isAvailable()) {
            return response()->json([
                'success' => false,
                'message' => 'Asset is not available for assignment',
            ], 422);
        }

        // Check if user is active
        if ($assignedTo->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'Cannot assign asset to inactive user',
            ], 422);
        }

        $assignmentData = [
            'heavy_equipment_unit' => $request->heavy_equipment_unit,
            'assignment_notes' => $request->assignment_notes,
            'expected_return_date' => $request->expected_return_date,
        ];

        $assignment = $asset->assignTo($assignedTo, $assignedBy, $assignmentData);

        return response()->json([
            'success' => true,
            'message' => 'Asset assigned successfully',
            'data' => $assignment->load(['asset', 'assignedTo', 'assignedBy']),
        ], 201);
    }

    /**
     * Return asset from assignment
     */
    public function return(Request $request, AssetAssignment $assignment): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'return_notes' => 'nullable|string',
            'condition_notes' => 'nullable|string',
            'new_status' => 'nullable|in:available,maintenance,damaged',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Check if assignment is active
        if (!$assignment->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Assignment is not active',
            ], 422);
        }

        $returnData = [
            'return_notes' => $request->return_notes,
            'condition_notes' => $request->condition_notes,
        ];

        $success = $assignment->asset->returnFromAssignment($returnData);

        if (!$success) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to return asset',
            ], 500);
        }

        // Update asset status if specified
        if ($request->new_status && $request->new_status !== 'available') {
            $assignment->asset->update(['status' => $request->new_status]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Asset returned successfully',
            'data' => $assignment->fresh(['asset', 'assignedTo', 'assignedBy']),
        ]);
    }

    /**
     * Mark assignment as lost
     */
    public function markAsLost(Request $request, AssetAssignment $assignment): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'notes' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Check if assignment is active
        if (!$assignment->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Assignment is not active',
            ], 422);
        }

        $assignment->markAsLost($request->notes);

        return response()->json([
            'success' => true,
            'message' => 'Asset marked as lost',
            'data' => $assignment->fresh(['asset', 'assignedTo', 'assignedBy']),
        ]);
    }

    /**
     * Mark assignment as damaged
     */
    public function markAsDamaged(Request $request, AssetAssignment $assignment): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'notes' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Check if assignment is active
        if (!$assignment->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Assignment is not active',
            ], 422);
        }

        $assignment->markAsDamaged($request->notes);

        return response()->json([
            'success' => true,
            'message' => 'Asset marked as damaged',
            'data' => $assignment->fresh(['asset', 'assignedTo', 'assignedBy']),
        ]);
    }

    /**
     * Get assignment details
     */
    public function show(AssetAssignment $assignment): JsonResponse
    {
        $assignment->load(['asset', 'assignedTo', 'assignedBy']);

        return response()->json([
            'success' => true,
            'data' => $assignment,
        ]);
    }

    /**
     * Update assignment details
     */
    public function update(Request $request, AssetAssignment $assignment): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'heavy_equipment_unit' => 'sometimes|nullable|string|max:255',
            'assignment_notes' => 'sometimes|nullable|string',
            'expected_return_date' => 'sometimes|nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $assignment->update($validator->validated());

        return response()->json([
            'success' => true,
            'message' => 'Assignment updated successfully',
            'data' => $assignment->fresh(['asset', 'assignedTo', 'assignedBy']),
        ]);
    }

    /**
     * Get overdue assignments
     */
    public function overdue(): JsonResponse
    {
        $assignments = AssetAssignment::overdue()
            ->with(['asset', 'assignedTo', 'assignedBy'])
            ->get();

        return response()->json([
            'success' => true,
            'data' => $assignments,
        ]);
    }

    /**
     * Get assignment statistics
     */
    public function statistics(): JsonResponse
    {
        $stats = [
            'total_assignments' => AssetAssignment::count(),
            'active_assignments' => AssetAssignment::where('status', 'active')->count(),
            'overdue_assignments' => AssetAssignment::overdue()->count(),
            'returned_assignments' => AssetAssignment::where('status', 'returned')->count(),
            'lost_assignments' => AssetAssignment::where('status', 'lost')->count(),
            'damaged_assignments' => AssetAssignment::where('status', 'damaged')->count(),
            'by_equipment_unit' => AssetAssignment::selectRaw('heavy_equipment_unit, COUNT(*) as count')
                ->whereNotNull('heavy_equipment_unit')
                ->groupBy('heavy_equipment_unit')
                ->get(),
            'recent_assignments' => AssetAssignment::with(['asset', 'assignedTo'])
                ->latest()
                ->limit(5)
                ->get(),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}