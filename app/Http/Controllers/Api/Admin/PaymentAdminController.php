<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PaymentAdminController extends Controller
{
    /**
     * Payments of one event, with a summary of the three statuses.
     * The oldest payments come first by default, so the queue is checked in order.
     */
    public function index(Request $request, Event $event): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'in:pending,verified,rejected'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Registration::query()
            ->where('event_id', $event->id)
            ->where('payment_status', '!=', Registration::PAYMENT_NOT_REQUIRED)
            ->when($request->filled('status'), fn (Builder $q) => $q->where('payment_status', $request->input('status')))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $term = '%' . $request->input('search') . '%';
                $q->where(function (Builder $q) use ($term) {
                    $q->where('name', 'like', $term)
                        ->orWhere('mobile', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('registration_no', 'like', $term);
                });
            })
            ->orderBy('created_at', $request->input('sort_dir', 'asc'))
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15));

        $names = $this->verifierNames($page->getCollection()->pluck('payment_verified_by'));
        $page->through(fn (Registration $registration) => $this->format($registration, $names));

        return response()->json(array_merge($page->toArray(), [
            'summary' => $this->summary($event),
        ]));
    }

    /**
     * Change the payment status of one registration.
     * A rejection needs a reason, which the attendee can read.
     */
    public function update(Request $request, Event $event, Registration $registration): JsonResponse
    {
        // Compared as numbers, because the database may return the id as a string
        abort_unless((int) $registration->event_id === (int) $event->id, 404);

        $data = $request->validate([
            'status' => ['required', 'in:pending,verified,rejected'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        if ($registration->payment_status === Registration::PAYMENT_NOT_REQUIRED) {
            throw ValidationException::withMessages([
                'status' => ['This registration does not need a payment.'],
            ]);
        }

        $this->assertRemark($data['status'], $data['remark'] ?? null);

        $registration->update($this->statusColumns($data['status'], $data['remark'] ?? null, $request->user()));

        $names = $this->verifierNames(collect([$registration->payment_verified_by]));

        return response()->json([
            'message' => 'Payment status updated.',
            'data' => $this->format($registration->fresh(), $names),
        ]);
    }

    /**
     * Verify or reject many payments at once.
     * Registrations that do not need a payment are skipped.
     */
    public function bulk(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
            'status' => ['required', 'in:verified,rejected'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        $this->assertRemark($data['status'], $data['remark'] ?? null);

        $updated = Registration::where('event_id', $event->id)
            ->whereIn('id', $data['ids'])
            ->where('payment_status', '!=', Registration::PAYMENT_NOT_REQUIRED)
            ->update($this->statusColumns($data['status'], $data['remark'] ?? null, $request->user()));

        return response()->json([
            'message' => $updated . ' payment(s) updated.',
            'updated' => $updated,
        ]);
    }

    /**
     * The columns that change with a payment status.
     */
    private function statusColumns(string $status, ?string $remark, User $admin): array
    {
        $isPending = $status === Registration::PAYMENT_PENDING;

        return [
            'payment_status' => $status,
            'payment_verified_by' => $isPending ? null : $admin->id,
            'payment_verified_at' => $isPending ? null : now(),
            'payment_remark' => $isPending ? null : $remark,
        ];
    }

    private function assertRemark(string $status, ?string $remark): void
    {
        if ($status === Registration::PAYMENT_REJECTED && trim((string) $remark) === '') {
            throw ValidationException::withMessages([
                'remark' => ['Enter a reason for rejecting the payment.'],
            ]);
        }
    }

    /**
     * Count and amount for each payment status of the event.
     */
    private function summary(Event $event): array
    {
        $rows = Registration::where('event_id', $event->id)
            ->where('payment_status', '!=', Registration::PAYMENT_NOT_REQUIRED)
            ->selectRaw('payment_status, COUNT(*) as total, COALESCE(SUM(payment_amount), 0) as amount')
            ->groupBy('payment_status')
            ->get()
            ->keyBy('payment_status');

        $block = function (string $status) use ($rows): array {
            $row = $rows->get($status);

            return [
                'count' => (int) ($row->total ?? 0),
                'amount' => (float) ($row->amount ?? 0),
            ];
        };

        return [
            'pending' => $block(Registration::PAYMENT_PENDING),
            'verified' => $block(Registration::PAYMENT_VERIFIED),
            'rejected' => $block(Registration::PAYMENT_REJECTED),
        ];
    }

    /**
     * Names of the admins who verified payments, found in one query.
     */
    private function verifierNames(Collection $ids): Collection
    {
        $ids = $ids->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return User::whereIn('id', $ids)->pluck('name', 'id');
    }

    private function format(Registration $registration, Collection $names): array
    {
        return [
            'id' => $registration->id,
            'registration_no' => $registration->registration_no,
            'name' => $registration->name,
            'mobile' => $registration->mobile,
            'email' => $registration->email,
            'city' => $registration->city,
            'payment_status' => $registration->payment_status,
            'payment_amount' => $registration->payment_amount,
            'payment_screenshot_url' => $registration->payment_screenshot_url,
            'payment_remark' => $registration->payment_remark,
            // razorpay = paid online and confirmed automatically, manual = checked by an admin
            'payment_method' => $registration->razorpay_payment_id ? 'razorpay' : 'manual',
            'razorpay_payment_id' => $registration->razorpay_payment_id,
            'payment_verified_at' => $registration->payment_verified_at,
            'payment_verified_by' => $registration->payment_verified_by
                ? $names->get($registration->payment_verified_by)
                : null,
            'registered_at' => $registration->created_at,
        ];
    }
}