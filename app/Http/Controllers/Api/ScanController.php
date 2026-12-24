<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Checkpoint;
use App\Models\CheckpointScan;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScanController extends Controller
{
    /**
     * Scan a QR code at a checkpoint.
     *
     * Result values the scanner screen can react to:
     *  allowed             green screen, 200
     *  already_scanned     red screen, 409
     *  invalid_qr          red screen, 404
     *  wrong_event         red screen, 422 (the QR belongs to another event)
     *  not_assigned        red screen, 403
     *  checkpoint_inactive red screen, 422
     */
    public function scan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:64'],
            'checkpoint_id' => ['required', 'integer'],
        ]);

        $user = $request->user();

        if (! $user->is_active) {
            return $this->error('account_inactive', 'Your account has been deactivated.', 403);
        }

        $checkpoint = Checkpoint::with('event:id,name')->find($data['checkpoint_id']);

        if (! $checkpoint) {
            return $this->error('checkpoint_not_found', 'Checkpoint not found.', 404);
        }

        if (! $checkpoint->is_active) {
            return $this->error('checkpoint_inactive', 'This checkpoint is not active.', 422);
        }

        if (! $this->canScanAt($user, $checkpoint)) {
            return $this->error('not_assigned', 'You are not assigned to this checkpoint.', 403);
        }

        $registration = Registration::where('qr_token', trim($data['token']))->first();

        if (! $registration) {
            return $this->error('invalid_qr', 'Invalid QR code.', 404);
        }

        // The QR must belong to the same event as the checkpoint
        if ($registration->event_id !== $checkpoint->event_id) {
            return $this->error('wrong_event', 'This QR code belongs to a different event.', 422);
        }

        try {
            // Insert directly and let the unique index decide.
            // This stays correct even if two staff scan the same QR at the same moment.
            $scan = CheckpointScan::create([
                'registration_id' => $registration->id,
                'checkpoint_id' => $checkpoint->id,
                'scanned_by' => $user->id,
                'scanned_at' => now(),
            ]);
        } catch (QueryException $e) {
            // 23000 = unique constraint violation, so this QR was already used here
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            $existing = CheckpointScan::with('scanner:id,name')
                ->where('registration_id', $registration->id)
                ->where('checkpoint_id', $checkpoint->id)
                ->first();

            $when = $existing?->scanned_at;

            return response()->json([
                'result' => 'already_scanned',
                'message' => $when
                    ? 'Already scanned at ' . $when->format('h:i A, d M Y') . '.'
                    : 'Already scanned.',
                'checkpoint' => $checkpoint->name,
                'attendee' => $this->attendee($registration),
                'scanned_at' => $when,
                'scanned_by' => $existing?->scanner?->name,
            ], 409);
        }

        return response()->json([
            'result' => 'allowed',
            'message' => 'Allowed.',
            'checkpoint' => $checkpoint->name,
            'attendee' => $this->attendee($registration),
            'scanned_at' => $scan->scanned_at,
        ]);
    }

    /**
     * The latest scans done by the logged in user (for the scanner screen history).
     */
    public function mine(Request $request): JsonResponse
    {
        $request->validate([
            'checkpoint_id' => ['nullable', 'integer'],
        ]);

        $scans = CheckpointScan::with(['registration:id,name,city,photo_path', 'checkpoint:id,name'])
            ->where('scanned_by', $request->user()->id)
            ->when($request->filled('checkpoint_id'), fn ($q) => $q->where('checkpoint_id', $request->input('checkpoint_id')))
            ->orderByDesc('scanned_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (CheckpointScan $scan) => [
                'id' => $scan->id,
                'attendee' => $scan->registration ? $this->attendee($scan->registration) : null,
                'checkpoint' => $scan->checkpoint?->name,
                'scanned_at' => $scan->scanned_at,
            ]);

        return response()->json(['data' => $scans]);
    }

    /**
     * Super admins can scan everywhere. Everyone else must belong to the checkpoint's event.
     * Admins can then scan at any checkpoint of that event, staff only where they are assigned.
     */
    private function canScanAt(User $user, Checkpoint $checkpoint): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if (! $checkpoint->event?->isAccessibleBy($user)) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        return $user->checkpoints()->where('checkpoints.id', $checkpoint->id)->exists();
    }

    /**
     * Attendee details shown to the scanning staff.
     * Mobile and email are deliberately not included.
     */
    private function attendee(Registration $registration): array
    {
        return [
            'id' => $registration->id,
            'name' => $registration->name,
            'city' => $registration->city,
            'photo_url' => $registration->photo_url,
        ];
    }

    private function error(string $result, string $message, int $status): JsonResponse
    {
        return response()->json([
            'result' => $result,
            'message' => $message,
        ], $status);
    }
}