<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\JsonResponse;

class PublicEventController extends Controller
{
    /**
     * Published events that have not ended yet.
     */
    public function index(): JsonResponse
    {
        $events = Event::where('is_published', true)
            ->where('end_at', '>=', now())
            ->orderBy('start_at')
            ->get()
            ->map(fn (Event $event) => $event->toPublicArray());

        return response()->json(['data' => $events]);
    }

    /**
     * One published event, found by its slug.
     */
    public function show(Event $event): JsonResponse
    {
        abort_unless($event->is_published, 404);

        return response()->json(['data' => $event->toPublicArray()]);
    }
}