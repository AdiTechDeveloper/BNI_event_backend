<?php

namespace App\Http\Middleware;

use App\Models\Attendee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only attendee accounts (App\Models\Attendee) may use the attendee portal API.
 * Staff tokens are also valid Sanctum tokens, so they are stopped here.
 */
class EnsureAttendee
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof Attendee) {
            return response()->json([
                'message' => 'Please log in with your registered mobile number or email.',
            ], 403);
        }

        return $next($request);
    }
}