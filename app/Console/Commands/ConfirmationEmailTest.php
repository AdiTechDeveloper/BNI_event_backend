<?php

namespace App\Console\Commands;

use App\Mail\RegistrationConfirmed;
use App\Models\Registration;
use App\Services\ConfirmationEmailSender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the confirmation email of a registration to any address, to check how it looks.
 *
 *   php artisan email:test-confirmation you@example.com
 *   php artisan email:test-confirmation you@example.com --reg=TRI-0008
 *
 * Or send it again to everyone of an event who gave an email but did not get it:
 *
 *   php artisan email:test-confirmation --resend=trident-expo-conclave-20
 */
class ConfirmationEmailTest extends Command
{
    protected $signature = 'email:test-confirmation
        {email? : Where to send the test}
        {--reg= : Registration number to use (default: the latest)}
        {--resend= : Event slug: send to everyone who gave an email and did not get it}';

    protected $description = 'Send a test of the registration confirmation email, or resend missed ones';

    public function handle(ConfirmationEmailSender $sender): int
    {
        $this->line('Mailer: ' . config('mail.default') . (config('mail.default') === 'log' ? ' (nothing is sent, the email is written to the log)' : ''));

        if ($slug = $this->option('resend')) {
            return $this->resend($sender, $slug);
        }

        $email = $this->argument('email');

        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Give an email address, for example: php artisan email:test-confirmation you@example.com');

            return self::FAILURE;
        }

        $registration = Registration::with('event')
            ->when($this->option('reg'), fn ($q, $no) => $q->where('registration_no', $no))
            ->latest('id')
            ->first();

        if (! $registration) {
            $this->error('No registration found.');

            return self::FAILURE;
        }

        $this->line("Using {$registration->registration_no} ({$registration->name}, {$registration->event?->name})");

        try {
            Mail::to($email)->send(new RegistrationConfirmed($registration));
        } catch (Throwable $e) {
            $this->error('Not sent: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Sent to {$email}. Check the inbox and the spam folder.");

        return self::SUCCESS;
    }

    private function resend(ConfirmationEmailSender $sender, string $slug): int
    {
        $pending = Registration::with('event')
            ->whereHas('event', fn ($q) => $q->where('slug', $slug))
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->whereNull('confirmation_email_sent_at')
            ->orderBy('id')
            ->get();

        $this->line("{$pending->count()} registrations did not get the email.");

        foreach ($pending as $registration) {
            $sender->send($registration);
            $registration->refresh();
            $this->line(($registration->confirmation_email_sent_at ? '  Sent    ' : '  Failed  ') . "{$registration->registration_no}  {$registration->email}"
                . ($registration->confirmation_email_error ? '  ' . mb_substr($registration->confirmation_email_error, 0, 100) : ''));
            usleep(300000);
        }

        return self::SUCCESS;
    }
}