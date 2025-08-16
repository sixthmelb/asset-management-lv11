<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class AssetController extends Controller
{
    /**
     * Display a listing of assets
     */
    public function index(Request $request): JsonResponse
    {
        $query = Asset::with(['currentAssignment.assignedTo']);

        // Apply filters
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('category')) {
            $query->where('category', $request->category);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('asset_code', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('manufacturer', 'like', "%{$search}%")
                  ->orWhere('model', 'like', "%{$search}%");
            });
        }

        // Pagination
        $perPage = $request->get('per_page', 15);
        $assets = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $assets,
        ]);
    }

    /**
     * Store a newly created asset
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'required|string|max:100',
            'purchase_price' => 'nullable|numeric|min:0',
            'purchase_date' => 'nullable|date',
            'manufacturer' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:100',
            'specifications' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        
        // Generate asset code if not provided
        if (!isset($data['asset_code'])) {
            $data['asset_code'] = Asset::generateAssetCode($data['category']);
        }

        $asset = Asset::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Asset created successfully',
            'data' => $asset,
        ], 201);
    }

    /**
     * Display the specified asset
     */
    public function show(Asset $asset): JsonResponse
    {
        $asset->load([
            'assignments' => function ($query) {
                $query->with(['assignedTo', 'assignedBy'])->latest();
            },
            'currentAssignment.assignedTo'
        ]);

        return response()->json([
            'success' => true,
            'data' => $asset,
        ]);
    }

    /**
     * Update the specified asset
     */
    public function update(Request $request, Asset $asset): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'category' => 'sometimes|required|string|max:100',
            'status' => 'sometimes|required|in:available,assigned,maintenance,damaged',
            'purchase_price' => 'sometimes|nullable|numeric|min:0',
            'purchase_date' => 'sometimes|nullable|date',
            'manufacturer' => 'sometimes|nullable|string|max:100',
            'model' => 'sometimes|nullable|string|max:100',
            'serial_number' => 'sometimes|nullable|string|max:100',
            'specifications' => 'sometimes|nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $asset->update($validator->validated());

        return response()->json([
            'success' => true,
            'message' => 'Asset updated successfully',
            'data' => $asset,
        ]);
    }

    /**
     * Remove the specified asset
     */
    public function destroy(Asset $asset): JsonResponse
    {
        // Check if asset is currently assigned
        if ($asset->isAssigned()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete asset that is currently assigned',
            ], 422);
        }

        $asset->delete();

        return response()->json([
            'success' => true,
            'message' => 'Asset deleted successfully',
        ]);
    }

    /**
     * Get asset assignment history
     */
    public function assignmentHistory(Asset $asset): JsonResponse
    {
        $history = $asset->getAssignmentHistory();

        return response()->json([
            'success' => true,
            'data' => $history,
        ]);
    }

    /**
     * Get asset statistics
     */
    public function statistics(): JsonResponse
    {
        $stats = [
            'total_assets' => Asset::count(),
            'available_assets' => Asset::where('status', 'available')->count(),
            'assigned_assets' => Asset::where('status', 'assigned')->count(),
            'maintenance_assets' => Asset::where('status', 'maintenance')->count(),
            'damaged_assets' => Asset::where('status', 'damaged')->count(),
            'by_category' => Asset::selectRaw('category, COUNT(*) as count')
                ->groupBy('category')
                ->get(),
            'recent_additions' => Asset::latest()
                ->limit(5)
                ->get(['id', 'asset_code', 'name', 'category', 'created_at']),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Search assets by various criteria
     */
    public function search(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
            'category' => 'nullable|string',
            'status' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $search = $request->query;
        $query = Asset::where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
              ->orWhere('asset_code', 'like', "%{$search}%")
              ->orWhere('description', 'like', "%{$search}%")
              ->orWhere('manufacturer', 'like', "%{$search}%")
              ->orWhere('model', 'like', "%{$search}%")
              ->orWhere('serial_number', 'like', "%{$search}%");
        });

        if ($request->category) {
            $query->where('category', $request->category);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        $assets = $query->with('currentAssignment.assignedTo')->get();

        return response()->json([
            'success' => true,
            'data' => $assets,
        ]);
    }
}