<?php

namespace App\Http\Middleware;

use App\Models\Event;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request into /admin/events/{event}/... only when the logged in user
 * belongs to that event (event_user table) or is the super admin.
 */
class EnsureEventAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Please log in to continue.'], 401);
        }

        // The route parameter can be the bound Event model or still a plain id
        $parameter = $request->route('event');
        $event = $parameter instanceof Event ? $parameter : Event::find($parameter);

        if (! $event) {
            return response()->json(['message' => 'Event not found.'], 404);
        }

        if (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) {
            return $next($request);
        }

        $belongsToEvent = $event->admins()->where('users.id', $user->id)->exists();

        if (! $belongsToEvent) {
            return response()->json(['message' => 'You do not have access to this event.'], 403);
        }

        return $next($request);
    }
}
