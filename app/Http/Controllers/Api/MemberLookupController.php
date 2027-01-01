<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Registration;
use App\Support\MemberCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public: a member types their mobile number and gets their form details back.
 * Only name, company and city are sent, never another member's email.
 */
class MemberLookupController extends Controller
{
    public function __invoke(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->is_published, 404);

        $request->validate([
            'mobile' => ['required', 'string', 'max:20'],
        ], [
            'mobile.required' => 'Please enter your mobile number.',
        ]);

        $mobile = MemberCheck::mobile($request->input('mobile'));

        if (! $mobile) {
            return response()->json([
                'message' => 'Please enter a valid 10 digit mobile number.',
                'errors' => ['mobile' => ['Please enter a valid 10 digit mobile number.']],
            ], 422);
        }

        if (! MemberCheck::publicSettings($event)) {
            return response()->json(['found' => false]);
        }

        // Already registered with this number: say so now, instead of after the whole form
        $alreadyRegistered = Registration::query()
            ->where('event_id', $event->id)
            ->where(fn ($q) => $q->where('mobile', $mobile)->orWhere('mobile', '91' . $mobile)->orWhere('mobile', '+91' . $mobile))
            ->exists();

        if ($alreadyRegistered) {
            return response()->json([
                'found' => true,
                'already_registered' => true,
                'message' => 'You have already registered with this mobile number. Open your pass to see your QR code.',
            ]);
        }

        $member = MemberCheck::findMember($event, $mobile);

        if (! $member) {
            return response()->json([
                'found' => false,
                'message' => 'We could not find this number in the member list. Please fill in the form.',
            ]);
        }

        $fields = $event->formFields()->where('is_active', true)->get();
        $prefill = MemberCheck::prefill($event, $member, $fields);

        // Email is never sent back, so nobody can read a member's email by typing their number
        unset($prefill['email']);

        return response()->json([
            'found' => true,
            'name' => $member->name,
            'prefill' => $prefill,
        ]);
    }
}