<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Registration;
use App\Services\RazorpayException;
use App\Services\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Online payment with a fixed amount Razorpay UPI QR code.
 * The attendee is found by the QR token of their entry pass, so no login is needed.
 */
class RazorpayPaymentController extends Controller
{
    public function __construct(private RazorpayService $razorpay)
    {
    }

    /**
     * Gives the payment QR of this registration. An open QR code is reused,
     * a new one is made only when there is none or the old one expired.
     */
    public function qr(string $token): JsonResponse
    {
        $registration = $this->findRegistration($token);
        $event = $registration->event;

        if ($registration->payment_status === Registration::PAYMENT_VERIFIED) {
            return $this->paidResponse($registration);
        }

        if ($registration->payment_status === Registration::PAYMENT_NOT_REQUIRED || ! $event->usesRazorpay()) {
            return response()->json(['message' => 'Online payment is not available for this registration.'], 422);
        }

        $stillOpen = $registration->razorpay_qr_id
            && $registration->razorpay_qr_expires_at
            && $registration->razorpay_qr_expires_at->isAfter(now()->addMinutes(10));

        if (! $stillOpen) {
            try {
                $qr = $this->razorpay->createQr($event, $registration);
            } catch (RazorpayException $exception) {
                return response()->json(['message' => $exception->getMessage()], 502);
            }

            $registration->update([
                'razorpay_qr_id' => $qr['id'],
                'razorpay_qr_image_url' => $qr['image_url'],
                'razorpay_qr_expires_at' => $qr['expires_at'],
            ]);
        }

        return response()->json([
            'status' => 'pending',
            'qr_image_url' => $registration->razorpay_qr_image_url,
            'amount' => $event->fee_amount,
            'expires_at' => $registration->razorpay_qr_expires_at,
        ]);
    }

    /**
     * Asks Razorpay whether this registration's QR code received the payment.
     * The ticket page calls this every few seconds while the QR is shown,
     * so payments are confirmed even when the webhook cannot reach the server.
     */
    public function status(string $token): JsonResponse
    {
        $registration = $this->findRegistration($token);
        $event = $registration->event;

        if ($registration->payment_status === Registration::PAYMENT_VERIFIED) {
            return $this->paidResponse($registration);
        }

        if (! $registration->razorpay_qr_id || ! $event->usesRazorpay()) {
            return response()->json(['status' => $registration->payment_status]);
        }

        try {
            $payments = $this->razorpay->qrPayments($event, $registration->razorpay_qr_id);
        } catch (RazorpayException $exception) {
            return response()->json(['status' => $registration->payment_status, 'message' => $exception->getMessage()]);
        }

        foreach ($payments as $payment) {
            if ($this->razorpay->isFullPayment($event, $payment)) {
                $this->razorpay->markPaid($registration, (string) $payment['id'], (int) $payment['amount']);

                return $this->paidResponse($registration->fresh());
            }
        }

        return response()->json(['status' => $registration->payment_status]);
    }

    /**
     * Razorpay calls this after a QR payment. The URL carries the event id,
     * because every event has its own Razorpay account and webhook secret.
     */
    public function webhook(Request $request, Event $event): JsonResponse
    {
        $secret = (string) $event->razorpay_webhook_secret;
        $rawBody = $request->getContent();

        if (! $this->razorpay->validWebhookSignature($rawBody, $request->header('X-Razorpay-Signature'), $secret)) {
            Log::warning('Razorpay webhook with a wrong signature', ['event_id' => $event->id]);

            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $payload = json_decode($rawBody, true) ?: [];

        if (($payload['event'] ?? '') !== 'qr_code.credited') {
            // Other webhook types are accepted but not needed
            return response()->json(['ok' => true]);
        }

        $qrId = data_get($payload, 'payload.qr_code.entity.id');
        $payment = data_get($payload, 'payload.payment.entity', []);

        $registration = Registration::where('event_id', $event->id)
            ->where('razorpay_qr_id', $qrId)
            ->first();

        if ($registration && is_array($payment) && $this->razorpay->isFullPayment($event, $payment)) {
            $this->razorpay->markPaid($registration, (string) $payment['id'], (int) $payment['amount']);
        }

        // Always 200 for a correctly signed webhook, so Razorpay does not keep retrying
        return response()->json(['ok' => true]);
    }

    private function findRegistration(string $token): Registration
    {
        $registration = Registration::with('event')->where('qr_token', $token)->first();

        abort_unless($registration, 404, 'Registration not found.');

        return $registration;
    }

    private function paidResponse(Registration $registration): JsonResponse
    {
        return response()->json([
            'status' => Registration::PAYMENT_VERIFIED,
            'message' => 'Payment received. Thank you!',
            'payment_verified_at' => $registration->payment_verified_at,
        ]);
    }
}
