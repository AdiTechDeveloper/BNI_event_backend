<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Registration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    /**
     * Public: fetch a registration by its QR token (used by the success page).
     */
    public function show(string $token): JsonResponse
    {
        $registration = Registration::with('event:id,name,slug,is_paid')
            ->where('qr_token', $token)
            ->firstOrFail();

        return response()->json([
            'data' => $registration->toAttendeeArray(),
            'payment' => $this->paymentBlock($registration),
            'qr_code' => $registration->qrDataUri(),
        ]);
    }

    /**
     * Public: return the QR code as a PNG image.
     * Useful for <img src="..."> tags, downloads and WhatsApp media.
     */
    public function qrImage(string $token): Response
    {
        $registration = Registration::where('qr_token', $token)->firstOrFail();

        return response($registration->qrPngBinary(400), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Public: upload a new payment screenshot, for example after a rejection.
     * The QR token identifies the attendee. Send the request as form-data.
     */
    public function uploadPaymentScreenshot(Request $request, string $token): JsonResponse
    {
        $registration = Registration::with('event:id,name,slug,is_paid')
            ->where('qr_token', $token)
            ->firstOrFail();

        if (! $registration->event?->is_paid
            || $registration->payment_status === Registration::PAYMENT_NOT_REQUIRED) {
            throw ValidationException::withMessages([
                'payment_screenshot' => ['No payment is required for this registration.'],
            ]);
        }

        if ($registration->payment_status === Registration::PAYMENT_VERIFIED) {
            throw ValidationException::withMessages([
                'payment_screenshot' => ['Your payment is already verified.'],
            ]);
        }

        $request->validate(
            ['payment_screenshot' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:4096']],
            [],
            ['payment_screenshot' => 'payment screenshot']
        );

        $newPath = $request->file('payment_screenshot')->store('registrations/payments', 'public');
        $oldPath = $registration->payment_screenshot_path;

        // The new screenshot goes back to the pending queue
        $registration->update([
            'payment_status' => Registration::PAYMENT_PENDING,
            'payment_screenshot_path' => $newPath,
            'payment_verified_by' => null,
            'payment_verified_at' => null,
            'payment_remark' => null,
        ]);

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'message' => 'Payment screenshot uploaded. It will be verified soon.',
            'payment' => $this->paymentBlock($registration->fresh('event:id,name,slug,is_paid')),
        ]);
    }

    /**
     * Payment details the attendee is allowed to see.
     * can_upload is true while the payment is pending or was rejected.
     */
    private function paymentBlock(Registration $registration): array
    {
        $isPaid = (bool) $registration->event?->is_paid;

        return [
            'is_paid' => $isPaid,
            'status' => $registration->payment_status,
            'amount' => $registration->payment_amount,
            'remark' => $registration->payment_remark,
            'screenshot_url' => $registration->payment_screenshot_url,
            'can_upload' => $isPaid && in_array($registration->payment_status, [
                Registration::PAYMENT_PENDING,
                Registration::PAYMENT_REJECTED,
            ], true),
        ];
    }
}