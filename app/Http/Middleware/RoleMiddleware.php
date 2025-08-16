<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        if (!$request->user()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $user = $request->user();
        $userRole = $user->role?->name;

        if (!$userRole) {
            return response()->json([
                'success' => false,
                'message' => 'No role assigned',
            ], 403);
        }

        if (in_array($userRole, $roles)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Insufficient permissions',
        ], 403);
    }
}


