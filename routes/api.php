<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AssetAssignmentController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\RoleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Public routes (no authentication required)
Route::prefix('v1')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
});

// Protected routes (authentication required)
Route::prefix('v1')->middleware(['auth:sanctum', 'active.user'])->group(function () {
    
    // Authentication routes
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::post('/refresh-token', [AuthController::class, 'refreshToken']);

    // Asset routes (all authenticated users can view assets)
    Route::get('/assets', [AssetController::class, 'index'])->middleware('permission:assets.read');
    Route::get('/assets/search', [AssetController::class, 'search'])->middleware('permission:assets.read');
    Route::get('/assets/statistics', [AssetController::class, 'statistics'])->middleware('permission:assets.read');
    Route::get('/assets/{asset}', [AssetController::class, 'show'])->middleware('permission:assets.read');
    Route::get('/assets/{asset}/history', [AssetController::class, 'assignmentHistory'])->middleware('permission:assets.read');
    
    // Asset management (admin and superadmin only)
    Route::middleware(['role:admin,superadmin'])->group(function () {
        Route::post('/assets', [AssetController::class, 'store'])->middleware('permission:assets.create');
        Route::put('/assets/{asset}', [AssetController::class, 'update'])->middleware('permission:assets.update');
        Route::delete('/assets/{asset}', [AssetController::class, 'destroy'])->middleware('permission:assets.delete');
    });

    // Asset Assignment routes
    Route::get('/assignments', [AssetAssignmentController::class, 'index'])->middleware('permission:assignments.read');
    Route::get('/assignments/overdue', [AssetAssignmentController::class, 'overdue'])->middleware('permission:assignments.read');
    Route::get('/assignments/statistics', [AssetAssignmentController::class, 'statistics'])->middleware('permission:assignments.read');
    Route::get('/assignments/{assignment}', [AssetAssignmentController::class, 'show'])->middleware('permission:assignments.read');
    
    // Assignment management (admin and superadmin only)
    Route::middleware(['role:admin,superadmin'])->group(function () {
        Route::post('/assignments', [AssetAssignmentController::class, 'assign'])->middleware('permission:assignments.create');
        Route::put('/assignments/{assignment}', [AssetAssignmentController::class, 'update'])->middleware('permission:assignments.update');
        Route::post('/assignments/{assignment}/return', [AssetAssignmentController::class, 'return'])->middleware('permission:assignments.update');
        Route::post('/assignments/{assignment}/lost', [AssetAssignmentController::class, 'markAsLost'])->middleware('permission:assignments.update');
        Route::post('/assignments/{assignment}/damaged', [AssetAssignmentController::class, 'markAsDamaged'])->middleware('permission:assignments.update');
    });

    // User Management routes (admin and superadmin only)
    Route::middleware(['role:admin,superadmin'])->group(function () {
        Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.read');
        Route::get('/users/search', [UserController::class, 'search'])->middleware('permission:users.read');
        Route::get('/users/statistics', [UserController::class, 'statistics'])->middleware('permission:users.read');
        Route::get('/users/{user}', [UserController::class, 'show'])->middleware('permission:users.read');
        Route::get('/users/{user}/assignments', [UserController::class, 'assignmentHistory'])->middleware('permission:users.read');
        
        // User creation and modification (superadmin only)
        Route::middleware(['superadmin'])->group(function () {
            Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create');
            Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.update');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.delete');
            Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.update');
            Route::post('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->middleware('permission:users.update');
        });
    });

    // Role Management routes (superadmin only)
    Route::middleware(['superadmin'])->group(function () {
        Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.read');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.create');
        Route::get('/roles/{role}', [RoleController::class, 'show'])->middleware('permission:roles.read');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete');
        
        // Permission management
        Route::get('/permissions', [RoleController::class, 'permissions'])->middleware('permission:permissions.manage');
        Route::get('/roles/default-permissions', [RoleController::class, 'defaultPermissions'])->middleware('permission:permissions.manage');
        Route::put('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->middleware('permission:permissions.manage');
        Route::post('/roles/{role}/permissions', [RoleController::class, 'addPermission'])->middleware('permission:permissions.manage');
        Route::delete('/roles/{role}/permissions', [RoleController::class, 'removePermission'])->middleware('permission:permissions.manage');
        Route::post('/roles/{role}/reset-permissions', [RoleController::class, 'resetToDefault'])->middleware('permission:permissions.manage');
        Route::post('/roles/{role}/toggle-status', [RoleController::class, 'toggleStatus'])->middleware('permission:roles.update');
    });

    // Dashboard/Overview routes (all authenticated users)
    Route::get('/dashboard', function (Request $request) {
        $user = $request->user();
        
        $data = [
            'user' => $user->load('role'),
            'permissions' => $user->role->permissions ?? [],
        ];

        // Add role-specific dashboard data
        if ($user->isSuperAdmin()) {
            $data['stats'] = [
                'total_users' => \App\Models\User::count(),
                'total_assets' => \App\Models\Asset::count(),
                'active_assignments' => \App\Models\AssetAssignment::where('status', 'active')->count(),
                'overdue_assignments' => \App\Models\AssetAssignment::overdue()->count(),
            ];
        } elseif ($user->isAdmin()) {
            $data['stats'] = [
                'total_assets' => \App\Models\Asset::count(),
                'available_assets' => \App\Models\Asset::where('status', 'available')->count(),
                'active_assignments' => \App\Models\AssetAssignment::where('status', 'active')->count(),
                'overdue_assignments' => \App\Models\AssetAssignment::overdue()->count(),
            ];
        } else {
            $data['my_assignments'] = $user->getActiveAssignments();
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    });
});

// Health check route
Route::get('/health', function () {
    return response()->json([
        'status' => 'OK',
        'timestamp' => now(),
        'version' => '1.0.0',
    ]);
});