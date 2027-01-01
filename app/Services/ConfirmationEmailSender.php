<?php

namespace App\Services;

use App\Mail\RegistrationConfirmed;
use App\Models\Registration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the confirmation email after registration. Never throws: a mail problem
 * must not undo the registration. The result is saved on the registration.
 */
class ConfirmationEmailSender
{
    public function send(Registration $registration): void
    {
        $email = trim((string) $registration->email);

        if (! config('confirmation_email.enabled') || $email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            Mail::to($email, $registration->name)->send(new RegistrationConfirmed($registration));

            $registration->forceFill([
                'confirmation_email_sent_at' => now(),
                'confirmation_email_error' => null,
            ])->save();
        } catch (Throwable $e) {
            Log::warning('Confirmation email failed', [
                'registration' => $registration->registration_no,
                'error' => $e->getMessage(),
            ]);

            $registration->forceFill([
                'confirmation_email_error' => mb_substr($e->getMessage(), 0, 250),
            ])->save();
        }
    }
}