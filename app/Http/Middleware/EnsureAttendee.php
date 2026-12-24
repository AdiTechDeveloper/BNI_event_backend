<?php

namespace App\Http\Middleware;

use App\Models\Attendee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows only attendee accounts that logged in with an email code.
 */
class EnsureAttendee
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof Attendee) {
            return response()->json([
                'message' => 'Please log in with your registered email to continue.',
            ], 403);
        }

        return $next($request);
    }
}