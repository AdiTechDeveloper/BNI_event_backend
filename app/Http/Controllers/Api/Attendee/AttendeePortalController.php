<?php

namespace App\Http\Controllers\Api\Attendee;

use App\Http\Controllers\Controller;
use App\Models\Checkpoint;
use App\Models\Registration;
use App\Services\CertificateGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class AttendeePortalController extends Controller
{
    /**
     * Every event the logged in attendee registered for, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $attendee = $request->user();

        $registrations = $attendee->registrationsQuery()
            ->with('event')
            // Count only scans at active checkpoints, so progress never goes above the total
            ->withCount(['scans as scanned_count' => function (Builder $query) {
                $query->whereHas('checkpoint', fn (Builder $q) => $q->where('is_active', true));
            }])
            ->latest('id')
            ->get();

        $activeCheckpointTotals = Checkpoint::whereIn('event_id', $registrations->pluck('event_id')->unique())
            ->where('is_active', true)
            ->selectRaw('event_id, COUNT(*) as total')
            ->groupBy('event_id')
            ->pluck('total', 'event_id');

        $data = $registrations->map(function (Registration $registration) use ($activeCheckpointTotals) {
            $event = $registration->event;

            return [
                'id' => $registration->id,
                'registration_no' => $registration->registration_no,
                'name' => $registration->name,
                'payment_status' => $registration->payment_status,
                'event' => [
                    'id' => $event->id,
                    'name' => $event->name,
                    'slug' => $event->slug,
                    'start_at' => $event->start_at,
                    'end_at' => $event->end_at,
                    'venue_name' => $event->venue_name,
                    'banner_url' => $event->banner_url,
                    'logo_url' => $event->logo_url,
                    'partner_logo_url' => $event->partner_logo_url,
                    'theme' => $event->resolvedTheme(),
                ],
                'progress' => [
                    'scanned' => (int) $registration->scanned_count,
                    'total' => (int) ($activeCheckpointTotals[$event->id] ?? 0),
                ],
                'certificate_released' => (bool) $event->certificate_released,
            ];
        });

        return response()->json(['data' => $data]);
    }

    /**
     * Full details of one registration: event info, QR, checkpoint progress and certificate.
     */
    public function show(Request $request, Registration $registration): JsonResponse
    {
        $this->ensureOwnRegistration($request, $registration);

        $registration->load('event');
        $event = $registration->event;

        $scansByCheckpoint = $registration->scans()->get()->keyBy('checkpoint_id');

        // Active checkpoints, plus inactive ones where this attendee was already scanned
        $checkpoints = Checkpoint::where('event_id', $event->id)
            ->where(function (Builder $query) use ($scansByCheckpoint) {
                $query->where('is_active', true)
                    ->orWhereIn('id', $scansByCheckpoint->keys());
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $checkpointList = $checkpoints->map(function (Checkpoint $checkpoint) use ($scansByCheckpoint) {
            $scan = $scansByCheckpoint->get($checkpoint->id);

            return [
                'id' => $checkpoint->id,
                'name' => $checkpoint->name,
                'description' => $checkpoint->description,
                'scanned' => $scan !== null,
                'scanned_at' => $scan?->scanned_at,
            ];
        });

        $certificate = $this->certificateState($registration, $scansByCheckpoint->count());

        return response()->json([
            'data' => [
                'registration' => array_merge($registration->toAttendeeArray(), [
                    'qr_image_url' => url('/api/registration/' . $registration->qr_token . '/qr'),
                ]),
                'event' => $event->toPublicArray(),
                'checkpoints' => $checkpointList,
                'progress' => [
                    'scanned' => $checkpointList->where('scanned', true)->count(),
                    'total' => $checkpointList->count(),
                ],
                'certificate' => [
                    'released' => (bool) $event->certificate_released,
                    'available' => $certificate['available'],
                    'reason' => $certificate['reason'],
                    // Needs the attendee Bearer token, so the frontend downloads it with fetch
                    'download_url' => $certificate['available']
                        ? url('/api/attendee/registrations/' . $registration->id . '/certificate')
                        : null,
                ],
            ],
        ]);
    }

    /**
     * Download the attendee's certificate as a PNG image.
     */
    public function certificate(
        Request $request,
        Registration $registration,
        CertificateGenerator $generator
    ): Response|JsonResponse {
        $this->ensureOwnRegistration($request, $registration);

        $registration->load('event');
        $certificate = $this->certificateState($registration, $registration->scans()->count());

        if (! $certificate['available']) {
            return response()->json(['message' => $certificate['reason']], 403);
        }

        $png = $generator->render($registration->event, $registration->name);
        $fileName = Str::slug($registration->event->name . ' certificate ' . $registration->name) . '.png';

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Whether this attendee can download a certificate now, and why not if they cannot.
     */
    private function certificateState(Registration $registration, int $totalScans): array
    {
        $event = $registration->event;
        $settings = CertificateGenerator::settingsFor($event);

        if (! $event->certificate_released) {
            return ['available' => false, 'reason' => 'Certificates have not been released yet.'];
        }

        if (! $event->certificate_template_path) {
            return ['available' => false, 'reason' => 'The certificate is not ready yet.'];
        }

        if ($settings['require_scan'] && $totalScans === 0) {
            return ['available' => false, 'reason' => 'A certificate is given only to attendees who attended the event.'];
        }

        return ['available' => true, 'reason' => null];
    }

    /**
     * An attendee can open only registrations made with their own email or mobile number.
     * A 404 is returned instead of 403, so other registration IDs are not revealed.
     */
    private function ensureOwnRegistration(Request $request, Registration $registration): void
    {
        if (! $request->user()->owns($registration)) {
            abort(404, 'Registration not found.');
        }
    }
}
