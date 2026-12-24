<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The optional event logo, shown above the event name on the public page and the pass.
 */
class EventMediaController extends Controller
{
    public function updateLogo(Request $request, Event $event): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
        ], [
            'logo.max' => 'The logo must be smaller than 2 MB.',
        ]);

        if ($event->logo_path) {
            Storage::disk('public')->delete($event->logo_path);
        }

        $event->update([
            'logo_path' => $request->file('logo')->store('events/logos', 'public'),
        ]);

        return response()->json([
            'message' => 'Logo saved.',
            'logo_url' => $event->fresh()->logo_url,
        ]);
    }

    public function removeLogo(Event $event): JsonResponse
    {
        if ($event->logo_path) {
            Storage::disk('public')->delete($event->logo_path);
            $event->update(['logo_path' => null]);
        }

        return response()->json([
            'message' => 'Logo removed.',
            'logo_url' => null,
        ]);
    }
}
