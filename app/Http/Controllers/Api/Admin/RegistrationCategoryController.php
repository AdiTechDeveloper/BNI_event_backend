<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Registration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Changes the kind of a registration, for example from delegate to visitor.
 */
class RegistrationCategoryController extends Controller
{
    /**
     * Kinds the admin can pick. Public form registrations are always "delegate".
     */
    public const CATEGORIES = [
        'delegate' => 'Delegate',
        'visitor' => 'Visitor',
        'exhibitor' => 'Exhibitor',
        'speaker' => 'Speaker',
        'sponsor' => 'Sponsor',
        'volunteer' => 'Volunteer',
        'vip' => 'VIP',
    ];

    public function options(): JsonResponse
    {
        return response()->json([
            'data' => collect(self::CATEGORIES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    public function update(Request $request, Event $event, Registration $registration): JsonResponse
    {
        abort_unless($registration->event_id === $event->id, 404);

        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
        ], [
            'category.in' => 'Please choose a category from the list.',
        ]);

        $registration->forceFill(['category' => $data['category']])->save();

        return response()->json([
            'message' => 'Category updated to ' . self::CATEGORIES[$data['category']] . '.',
            'data' => ['id' => $registration->id, 'category' => $registration->category],
        ]);
    }
}