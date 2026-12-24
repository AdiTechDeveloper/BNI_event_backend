<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only staff and admin accounts (App\Models\User) may use the admin and scanner API.
 * Attendee tokens are also valid Sanctum tokens, so they are stopped here.
 */
class EnsureStaffUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof User) {
            return response()->json([
                'message' => 'Please sign in with your staff account.',
            ], 403);
        }

        return $next($request);
    }
}