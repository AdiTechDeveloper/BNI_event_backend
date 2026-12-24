<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Checkpoint;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MyCheckpointController extends Controller
{
    /**
     * Active checkpoints the logged in user can scan at.
     * Super admin: every event. Admin: checkpoints of their events.
     * Staff: only the assigned checkpoints of events they belong to.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasRole('super_admin')) {
            $query = Checkpoint::query();
        } elseif ($user->hasRole('admin')) {
            $query = Checkpoint::whereIn('event_id', Event::accessibleBy($user)->select('events.id'));
        } else {
            $query = Checkpoint::whereHas('staff', fn ($q) => $q->where('users.id', $user->id))
                ->whereHas('event', fn ($q) => $q->accessibleBy($user));
        }

        $checkpoints = $query
            ->where('is_active', true)
            ->with('event:id,name,slug,start_at,end_at')
            ->orderBy('event_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Checkpoint $checkpoint) => [
                'id' => $checkpoint->id,
                'name' => $checkpoint->name,
                'description' => $checkpoint->description,
                'event' => $checkpoint->event ? [
                    'id' => $checkpoint->event->id,
                    'name' => $checkpoint->event->name,
                    'slug' => $checkpoint->event->slug,
                    'start_at' => $checkpoint->event->start_at,
                    'end_at' => $checkpoint->event->end_at,
                ] : null,
            ]);

        return response()->json(['data' => $checkpoints]);
    }
}