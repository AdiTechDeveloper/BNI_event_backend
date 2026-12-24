<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\RazorpayException;
use App\Services\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * How attendees of a paid event pay: manually (UPI ID or QR image + screenshot)
 * or automatically with Razorpay. Secrets are never sent back, only whether they are saved.
 */
class PaymentSettingsController extends Controller
{
    public function __construct(private RazorpayService $razorpay)
    {
    }

    public function show(Event $event): JsonResponse
    {
        return response()->json(['data' => $this->payload($event)]);
    }

    /**
     * POST with form-data, because the payment QR image is a file.
     * Empty secret fields keep the saved secret.
     */
    public function update(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            'payment_mode' => ['sometimes', Rule::in(['manual', 'razorpay'])],
            'razorpay_key_id' => ['nullable', 'string', 'max:100', 'regex:/^rzp_(test|live)_[A-Za-z0-9]+$/'],
            'razorpay_key_secret' => ['nullable', 'string', 'max:100'],
            'razorpay_webhook_secret' => ['nullable', 'string', 'max:200'],
            'payment_qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_payment_qr' => ['sometimes', 'boolean'],
        ], [
            'razorpay_key_id.regex' => 'The Key ID must look like rzp_test_... or rzp_live_...',
        ]);

        $mode = $data['payment_mode'] ?? $event->payment_mode ?? 'manual';
        $keyId = filled($data['razorpay_key_id'] ?? null) ? trim($data['razorpay_key_id']) : $event->razorpay_key_id;
        $keySecret = filled($data['razorpay_key_secret'] ?? null) ? trim($data['razorpay_key_secret']) : $event->razorpay_key_secret;

        if ($mode === 'razorpay') {
            if (! $keyId || ! $keySecret) {
                throw ValidationException::withMessages([
                    'razorpay_key_secret' => ['Please enter the Razorpay Key ID and Key Secret.'],
                ]);
            }

            // New keys are checked with Razorpay before they are saved
            $keysChanged = $keyId !== $event->razorpay_key_id || filled($data['razorpay_key_secret'] ?? null);

            if ($keysChanged) {
                try {
                    $this->razorpay->verifyCredentials($keyId, $keySecret);
                } catch (RazorpayException $exception) {
                    throw ValidationException::withMessages(['razorpay_key_secret' => [$exception->getMessage()]]);
                }
            }
        }

        $updates = [
            'payment_mode' => $mode,
            'razorpay_key_id' => $keyId,
        ];

        if (filled($data['razorpay_key_secret'] ?? null)) {
            $updates['razorpay_key_secret'] = trim($data['razorpay_key_secret']);
        }

        if (filled($data['razorpay_webhook_secret'] ?? null)) {
            $updates['razorpay_webhook_secret'] = trim($data['razorpay_webhook_secret']);
        }

        if ($request->hasFile('payment_qr')) {
            $this->deleteFile($event->payment_qr_path);
            $updates['payment_qr_path'] = $request->file('payment_qr')->store('events/payment-qr', 'public');
        } elseif ($request->boolean('remove_payment_qr')) {
            $this->deleteFile($event->payment_qr_path);
            $updates['payment_qr_path'] = null;
        }

        $event->update($updates);

        return response()->json([
            'message' => 'Payment settings saved.',
            'data' => $this->payload($event->fresh()),
        ]);
    }

    private function payload(Event $event): array
    {
        return [
            'payment_mode' => $event->payment_mode ?: 'manual',
            'razorpay_key_id' => $event->razorpay_key_id,
            'has_key_secret' => filled($event->razorpay_key_secret),
            'has_webhook_secret' => filled($event->razorpay_webhook_secret),
            'online_payment_ready' => $event->usesRazorpay(),
            'webhook_url' => url('/api/razorpay/webhook/' . $event->id),
            'payment_qr_url' => $event->payment_qr_url,
        ];
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
