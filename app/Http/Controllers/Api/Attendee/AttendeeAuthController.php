<?php

namespace App\Http\Controllers\Api\Attendee;

use App\Http\Controllers\Controller;
use App\Models\Attendee;
use App\Models\AttendeeOtp;
use App\Models\Registration;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Attendee login without a password.
 * Mobile number -> 6 digit code on WhatsApp. Email -> 6 digit code by email.
 */
class AttendeeAuthController extends Controller
{
    private const CODE_MINUTES = 10;
    private const RESEND_SECONDS = 60;
    private const MAX_ATTEMPTS = 5;

    public function __construct(private WhatsAppService $whatsapp)
    {
    }

    /**
     * Body: { "login": "9876543210" } or { "login": "you@example.com" }
     * The older { "email": "..." } body still works.
     */
    public function requestCode(Request $request): JsonResponse
    {
        [$channel, $destination] = $this->readLogin($request);

        if (! $this->hasRegistration($channel, $destination)) {
            return response()->json([
                'message' => $channel === AttendeeOtp::CHANNEL_WHATSAPP
                    ? 'We could not find a registration with this mobile number. Please use the number you registered with.'
                    : 'We could not find a registration with this email. Please use the email you registered with.',
                'errors' => ['login' => ['No registration found.']],
            ], 404);
        }

        if ($channel === AttendeeOtp::CHANNEL_WHATSAPP && ! $this->whatsapp->isEnabled('otp')) {
            return response()->json([
                'message' => 'Login with mobile number is not available right now. Please use your email.',
            ], 503);
        }

        // One code per minute
        $last = AttendeeOtp::where('channel', $channel)->where('destination', $destination)->latest('id')->first();

        if ($last && $last->sent_at->gt(now()->subSeconds(self::RESEND_SECONDS))) {
            $wait = self::RESEND_SECONDS - (int) $last->sent_at->diffInSeconds(now(), true);
            $wait = max(1, $wait);

            return response()->json([
                'message' => "Please wait {$wait} seconds before asking for a new code.",
                'resend_after_seconds' => $wait,
            ], 429);
        }

        $code = (string) random_int(100000, 999999);

        AttendeeOtp::where('channel', $channel)->where('destination', $destination)->delete();

        $otp = AttendeeOtp::create([
            'channel' => $channel,
            'destination' => $destination,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
            'sent_at' => now(),
        ]);

        try {
            $channel === AttendeeOtp::CHANNEL_WHATSAPP
                ? $this->whatsapp->sendLoginCode($destination, $code, $this->whatsappText($code))
                : $this->sendEmail($destination, $code);
        } catch (Throwable $e) {
            $otp->delete();
            Log::error('Attendee login code could not be sent', ['channel' => $channel, 'error' => $e->getMessage()]);

            return response()->json(array_filter([
                'message' => $channel === AttendeeOtp::CHANNEL_WHATSAPP
                    ? 'We could not send the WhatsApp message right now. Please try again in a minute or use your email.'
                    : 'We could not send the email right now. Please try again in a minute.',
                'debug_error' => app()->isLocal() ? $e->getMessage() : null,
            ]), 503);
        }

        $response = [
            'message' => $channel === AttendeeOtp::CHANNEL_WHATSAPP
                ? 'We have sent a 6 digit code to your WhatsApp.'
                : 'We have sent a 6 digit code to your email.',
            'channel' => $channel,
            'resend_after_seconds' => self::RESEND_SECONDS,
            'expires_in_minutes' => self::CODE_MINUTES,
        ];

        // Only on a developer machine while nothing is really sent
        if (app()->isLocal() && $this->isTestDelivery($channel)) {
            $response['dev_code'] = $code;
        }

        return response()->json($response);
    }

    /**
     * Body: { "login": "...", "code": "123456" }
     */
    public function verifyCode(Request $request): JsonResponse
    {
        [$channel, $destination] = $this->readLogin($request);

        $request->validate([
            'code' => ['required', 'digits:6'],
        ], [
            'code.required' => 'Please enter the 6 digit code.',
            'code.digits' => 'The code has 6 digits.',
        ]);

        $otp = AttendeeOtp::where('channel', $channel)->where('destination', $destination)->latest('id')->first();

        if (! $otp || $otp->expires_at->isPast()) {
            $otp?->delete();

            return $this->codeError('This code has expired. Please ask for a new one.');
        }

        if ($otp->attempts >= self::MAX_ATTEMPTS) {
            $otp->delete();

            return $this->codeError('Too many wrong tries. Please ask for a new code.');
        }

        if (! Hash::check((string) $request->input('code'), $otp->code_hash)) {
            $otp->increment('attempts');
            $left = self::MAX_ATTEMPTS - $otp->attempts;

            return $this->codeError($left > 0
                ? "The code is not correct. {$left} tries left."
                : 'Too many wrong tries. Please ask for a new code.');
        }

        $otp->delete();

        $column = $channel === AttendeeOtp::CHANNEL_WHATSAPP ? 'mobile' : 'email';
        $latest = Registration::where($column, $destination)->latest('id')->first();

        $attendee = Attendee::firstOrCreate([$column => $destination], ['name' => $latest?->name]);

        if (! $attendee->name && $latest?->name) {
            $attendee->update(['name' => $latest->name]);
        }

        $token = $attendee->createToken('attendee-portal')->plainTextToken;

        return response()->json([
            'message' => 'You are logged in.',
            'token' => $token,
            'attendee' => $attendee->toPortalArray(),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['attendee' => $request->user()->toPortalArray()]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'You are logged out.']);
    }

    /**
     * Works out whether the attendee typed a mobile number or an email.
     *
     * @return array{0: string, 1: string} [channel, destination]
     */
    private function readLogin(Request $request): array
    {
        $login = trim((string) ($request->input('login') ?? $request->input('email') ?? $request->input('mobile') ?? ''));

        if ($login === '') {
            abort(response()->json([
                'message' => 'Please enter your mobile number or email.',
                'errors' => ['login' => ['Please enter your mobile number or email.']],
            ], 422));
        }

        if (str_contains($login, '@')) {
            $email = strtolower($login);

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                abort(response()->json([
                    'message' => 'Please enter a valid email address.',
                    'errors' => ['login' => ['Please enter a valid email address.']],
                ], 422));
            }

            return [AttendeeOtp::CHANNEL_EMAIL, $email];
        }

        $mobile = preg_replace('/[^\d+]/', '', $login);
        $mobile = preg_replace('/^(\+91|91|0)(?=\d{10}$)/', '', $mobile);

        if (! preg_match('/^[6-9]\d{9}$/', $mobile)) {
            abort(response()->json([
                'message' => 'Please enter a valid 10 digit mobile number.',
                'errors' => ['login' => ['Please enter a valid 10 digit mobile number.']],
            ], 422));
        }

        return [AttendeeOtp::CHANNEL_WHATSAPP, $mobile];
    }

    private function hasRegistration(string $channel, string $destination): bool
    {
        $column = $channel === AttendeeOtp::CHANNEL_WHATSAPP ? 'mobile' : 'email';

        return Registration::where($column, $destination)->exists();
    }

    private function isTestDelivery(string $channel): bool
    {
        return $channel === AttendeeOtp::CHANNEL_WHATSAPP
            ? $this->whatsapp->isLogOnly('otp')
            : in_array(config('mail.default'), ['log', 'array'], true);
    }

    private function whatsappText(string $code): string
    {
        return "{$code} is your login code for " . config('app.name') . ".\n\n"
            . 'It is valid for ' . self::CODE_MINUTES . " minutes. Do not share this code with anyone.";
    }

    private function sendEmail(string $email, string $code): void
    {
        $appName = e(config('app.name'));
        $minutes = self::CODE_MINUTES;

        $html = <<<HTML
<div style="font-family:Arial,Helvetica,sans-serif;max-width:480px;margin:0 auto;padding:32px 24px;color:#111111">
  <p style="font-size:16px;margin:0 0 16px">Your login code for {$appName} is:</p>
  <p style="font-size:34px;font-weight:bold;letter-spacing:8px;margin:0 0 16px">{$code}</p>
  <p style="font-size:14px;color:#5c5a57;margin:0">It is valid for {$minutes} minutes. If you did not ask for this code, you can ignore this email.</p>
</div>
HTML;

        Mail::html($html, function ($message) use ($email, $code, $appName) {
            $message->to($email)->subject("{$code} is your login code for " . html_entity_decode($appName));
        });
    }

    private function codeError(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'errors' => ['code' => [$message]],
        ], 422);
    }
}