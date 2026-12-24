<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Registration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Talks to the Razorpay API with the keys of one event.
 * Every event can use a different Razorpay account.
 */
class RazorpayService
{
    private const BASE_URL = 'https://api.razorpay.com/v1';

    // How long one QR code stays open for payment
    private const QR_VALID_HOURS = 24;

    /**
     * Checks that a Key ID and Key Secret work, by asking Razorpay for one payment.
     */
    public function verifyCredentials(string $keyId, string $keySecret): void
    {
        $response = $this->send(fn () => $this->client($keyId, $keySecret)->get(self::BASE_URL . '/payments', ['count' => 1]));

        if ($response->status() === 401) {
            throw new RazorpayException('The Razorpay Key ID or Key Secret is not correct.');
        }

        if ($response->failed()) {
            throw new RazorpayException($this->errorText($response));
        }
    }

    /**
     * Creates a single-use UPI QR code for the exact event fee.
     *
     * @return array{id: string, image_url: string, expires_at: \Illuminate\Support\Carbon}
     */
    public function createQr(Event $event, Registration $registration): array
    {
        $expiresAt = now()->addHours(self::QR_VALID_HOURS);

        $response = $this->send(fn () => $this->eventClient($event)->post(self::BASE_URL . '/payments/qr_codes', [
            'type' => 'upi_qr',
            'name' => Str::limit($event->name, 40, ''),
            'usage' => 'single_use',
            'fixed_amount' => true,
            'payment_amount' => $this->amountInPaise($event),
            'description' => Str::limit('Registration ' . ($registration->registration_no ?: $registration->id), 60, ''),
            'close_by' => $expiresAt->timestamp,
            'notes' => [
                'event_id' => (string) $event->id,
                'registration_id' => (string) $registration->id,
                'registration_no' => (string) $registration->registration_no,
            ],
        ]));

        if ($response->failed()) {
            Log::warning('Razorpay QR code could not be created', [
                'event_id' => $event->id,
                'registration_id' => $registration->id,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            throw new RazorpayException($this->errorText($response));
        }

        return [
            'id' => (string) $response->json('id'),
            'image_url' => (string) $response->json('image_url'),
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Payments received on one QR code.
     */
    public function qrPayments(Event $event, string $qrId): array
    {
        $response = $this->send(fn () => $this->eventClient($event)->get(self::BASE_URL . '/payments/qr_codes/' . urlencode($qrId) . '/payments'));

        if ($response->failed()) {
            throw new RazorpayException($this->errorText($response));
        }

        return $response->json('items') ?? [];
    }

    /**
     * Razorpay signs every webhook with the webhook secret (HMAC SHA256 of the raw body).
     */
    public function validWebhookSignature(string $rawBody, ?string $signature, string $secret): bool
    {
        if (! $signature || $secret === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    /**
     * Marks the registration as paid. Safe to call twice (webhook and status check).
     */
    public function markPaid(Registration $registration, string $paymentId, int $amountInPaise): bool
    {
        if ($registration->payment_status === Registration::PAYMENT_VERIFIED) {
            return false;
        }

        $registration->update([
            'payment_status' => Registration::PAYMENT_VERIFIED,
            'payment_amount' => $amountInPaise / 100,
            'payment_verified_by' => null,
            'payment_verified_at' => now(),
            'payment_remark' => 'Paid online via Razorpay',
            'razorpay_payment_id' => $paymentId,
        ]);

        return true;
    }

    /**
     * A captured payment of at least the event fee counts as paid.
     */
    public function isFullPayment(Event $event, array $payment): bool
    {
        return ($payment['status'] ?? '') === 'captured'
            && (int) ($payment['amount'] ?? 0) >= $this->amountInPaise($event);
    }

    public function amountInPaise(Event $event): int
    {
        return (int) round(((float) $event->fee_amount) * 100);
    }

    private function eventClient(Event $event): PendingRequest
    {
        if (! $event->usesRazorpay()) {
            throw new RazorpayException('Online payment is not set up for this event.');
        }

        return $this->client($event->razorpay_key_id, $event->razorpay_key_secret);
    }

    private function client(string $keyId, string $keySecret): PendingRequest
    {
        return Http::withBasicAuth($keyId, $keySecret)
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            report($exception);
            throw new RazorpayException('We could not reach Razorpay right now. Please try again in a minute.');
        }
    }

    private function errorText(Response $response): string
    {
        $description = $response->json('error.description');

        return is_string($description) && $description !== ''
            ? 'Razorpay: ' . $description
            : 'Razorpay could not complete the request. Please try again.';
    }
}
