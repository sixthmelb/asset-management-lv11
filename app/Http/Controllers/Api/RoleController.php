<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class RoleController extends Controller
{
    /**
     * Display a listing of roles
     */
    public function index(): JsonResponse
    {
        $roles = Role::withCount('users')->get();

        return response()->json([
            'success' => true,
            'data' => $roles,
        ]);
    }

    /**
     * Store a newly created role
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:roles,name',
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
            'is_active' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $role = Role::create($validator->validated());

        return response()->json([
            'success' => true,
            'message' => 'Role created successfully',
            'data' => $role,
        ], 201);
    }

    /**
     * Display the specified role
     */
    public function show(Role $role): JsonResponse
    {
        $role->load('users:id,name,email,status');

        return response()->json([
            'success' => true,
            'data' => $role,
        ]);
    }

    /**
     * Update the specified role
     */
    public function update(Request $request, Role $role): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255|unique:roles,name,' . $role->id,
            'display_name' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'permissions' => 'sometimes|nullable|array',
            'permissions.*' => 'string',
            'is_active' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $role->update($validator->validated());

        return response()->json([
            'success' => true,
            'message' => 'Role updated successfully',
            'data' => $role,
        ]);
    }

    /**
     * Remove the specified role
     */
    public function destroy(Role $role): JsonResponse
    {
        // Prevent deletion of system roles
        if (in_array($role->name, ['superadmin', 'admin', 'user'])) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete system roles',
            ], 422);
        }

        // Check if role has users
        if ($role->users()->count() > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete role that has assigned users',
            ], 422);
        }

        $role->delete();

        return response()->json([
            'success' => true,
            'message' => 'Role deleted successfully',
        ]);
    }

    /**
     * Get all available permissions
     */
    public function permissions(): JsonResponse
    {
        $permissions = [
            'users' => [
                'users.create' => 'Create Users',
                'users.read' => 'View Users',
                'users.update' => 'Update Users',
                'users.delete' => 'Delete Users',
            ],
            'roles' => [
                'roles.create' => 'Create Roles',
                'roles.read' => 'View Roles',
                'roles.update' => 'Update Roles',
                'roles.delete' => 'Delete Roles',
            ],
            'assets' => [
                'assets.create' => 'Create Assets',
                'assets.read' => 'View Assets',
                'assets.update' => 'Update Assets',
                'assets.delete' => 'Delete Assets',
            ],
            'assignments' => [
                'assignments.create' => 'Create Assignments',
                'assignments.read' => 'View Assignments',
                'assignments.update' => 'Update Assignments',
                'assignments.delete' => 'Delete Assignments',
            ],
            'system' => [
                'permissions.manage' => 'Manage Permissions',
                'system.reports' => 'View System Reports',
                'system.settings' => 'Manage System Settings',
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $permissions,
        ]);
    }

    /**
     * Update role permissions
     */
    public function updatePermissions(Request $request, Role $role): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'permissions' => 'required|array',
            'permissions.*' => 'string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $role->update(['permissions' => $request->permissions]);

        return response()->json([
            'success' => true,
            'message' => 'Role permissions updated successfully',
            'data' => $role,
        ]);
    }

    /**
     * Add permission to role
     */
    public function addPermission(Request $request, Role $role): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'permission' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $role->addPermission($request->permission);

        return response()->json([
            'success' => true,
            'message' => 'Permission added successfully',
            'data' => $role->fresh(),
        ]);
    }

    /**
     * Remove permission from role
     */
    public function removePermission(Request $request, Role $role): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'permission' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors(),
            ], 422);
        }

        $role->removePermission($request->permission);

        return response()->json([
            'success' => true,
            'message' => 'Permission removed successfully',
            'data' => $role->fresh(),
        ]);
    }

    /**
     * Get default permissions for each system role
     */
    public function defaultPermissions(): JsonResponse
    {
        $defaultPermissions = Role::getDefaultPermissions();

        return response()->json([
            'success' => true,
            'data' => $defaultPermissions,
        ]);
    }

    /**
     * Reset role to default permissions
     */
    public function resetToDefault(Role $role): JsonResponse
    {
        $defaultPermissions = Role::getDefaultPermissions();
        
        if (!isset($defaultPermissions[$role->name])) {
            return response()->json([
                'success' => false,
                'message' => 'No default permissions defined for this role',
            ], 422);
        }

        $role->update(['permissions' => $defaultPermissions[$role->name]]);

        return response()->json([
            'success' => true,
            'message' => 'Role permissions reset to default',
            'data' => $role,
        ]);
    }

    /**
     * Toggle role status
     */
    public function toggleStatus(Role $role): JsonResponse
    {
        $newStatus = !$role->is_active;
        $role->update(['is_active' => $newStatus]);

        $statusText = $newStatus ? 'activated' : 'deactivated';

        return response()->json([
            'success' => true,
            'message' => "Role {$statusText} successfully",
            'data' => $role,
        ]);
    }
}