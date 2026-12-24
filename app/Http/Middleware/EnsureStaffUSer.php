<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows only admin, staff and super admin accounts (the users table).
 * Attendee tokens are also valid Sanctum tokens, so they must be blocked here.
 */
class EnsureStaffUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof User) {
            return response()->json([
                'message' => 'This account cannot access this area.',
            ], 403);
        }

        return $next($request);
    }
}