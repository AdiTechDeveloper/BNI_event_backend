<?php

namespace App\Services;

use App\Models\Registration;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The WhatsApp thank-you message sent right after someone registers.
 */
class WelcomeMessageSender
{
    public const DEFAULT_TEMPLATE = "Hello {name},\n\n"
        . "Thank you for registering for {event}.\n\n"
        . "Registration ID: {registration_no}\n"
        . "Date: {date}\n"
        . "Venue: {venue}\n\n"
        . "Your entry pass (QR code): {pass_link}\n"
        . "{payment_note}\n"
        . "Please show this QR code at the entry.";

    /** Words the admin can use in the message */
    public const PLACEHOLDERS = ['{name}', '{event}', '{registration_no}', '{date}', '{venue}', '{pass_link}', '{payment_note}'];

    /**
     * Values an approved template can use, see WHATSAPP_WELCOME_FIELDS.
     * A fixed text can also be sent with "text:", for example "text:To be announced".
     */
    public const TEMPLATE_FIELDS = ['name', 'event', 'registration_no', 'registered_on', 'event_date', 'date', 'venue', 'map_link', 'pass_link'];

    public function __construct(private WhatsAppService $whatsapp)
    {
    }

    /**
     * Never throws: a failed message must not undo the registration.
     * The result is saved on the registration so the admin can see it.
     */
    public function send(Registration $registration): void
    {
        $registration->loadMissing('event');
        $event = $registration->event;

        if (! $event || ! $event->whatsapp_welcome_enabled || ! $this->whatsapp->isEnabled('welcome') || ! $registration->mobile) {
            return;
        }

        try {
            $this->whatsapp->sendWelcome(
                $registration->mobile,
                $this->templateValues($registration),
                $this->message($registration),
                $this->qrImageUrl($registration)
            );

            $registration->forceFill([
                'whatsapp_welcome_sent_at' => now(),
                'whatsapp_welcome_error' => null,
            ] + ($this->whatsapp->sendsWelcomeQr() ? ['qr_sent_at' => now()] : []))->saveQuietly();
        } catch (Throwable $e) {
            Log::warning('WhatsApp thank-you message failed', [
                'registration_id' => $registration->id,
                'error' => $e->getMessage(),
            ]);

            $registration->forceFill([
                'whatsapp_welcome_error' => mb_substr($e->getMessage(), 0, 250),
            ])->saveQuietly();
        }
    }

    /**
     * Values for the approved template, in the order set by WHATSAPP_WELCOME_FIELDS.
     * Example: "name,registration_no,venue" -> {{1}} name, {{2}} registration ID, {{3}} venue.
     */
    public function templateValues(Registration $registration): array
    {
        $all = [
            'name' => $registration->name,
            'event' => $registration->event->name,
            'registration_no' => $registration->registration_no ?: '-',
            // The day the person registered, without time: 24 December 2026
            'registered_on' => $this->registeredOnText($registration),
            // The event day, without time: Sunday, 7 February 2027
            'event_date' => $this->eventDateText($registration),
            // The event day with time: Sunday, 7 February 2027, 10:00 AM
            'date' => $this->dateText($registration),
            'venue' => $this->venueText($registration),
            // The Google Maps link from Event settings, or "To be announced" until it is added
            'map_link' => trim((string) $registration->event->map_url) ?: 'To be announced',
            'pass_link' => $this->passLink($registration),
        ];

        return self::pick($all);
    }

    /**
     * The values listed in WHATSAPP_WELCOME_FIELDS, in that order.
     * "text:To be announced" sends that text as it is.
     */
    public static function pick(array $all): array
    {
        $fields = config('whatsapp.welcome_fields') ?: ['name', 'event', 'registration_no', 'date', 'venue', 'pass_link'];
        $values = [];

        foreach ($fields as $field) {
            if (str_starts_with($field, 'text:')) {
                $values[] = trim(substr($field, 5)) ?: '-';
            } elseif (array_key_exists($field, $all)) {
                $values[] = $all[$field];
            }
        }

        return $values;
    }

    private function registeredOnText(Registration $registration): string
    {
        $created = $registration->created_at ?? now();

        return $created->copy()->timezone(config('whatsapp.timezone', 'Asia/Kolkata'))->format('j F Y');
    }

    private function eventDateText(Registration $registration): string
    {
        $start = $registration->event->start_at;

        return $start
            ? $start->copy()->timezone(config('whatsapp.timezone', 'Asia/Kolkata'))->format('l, j F Y')
            : 'To be announced';
    }

    private function dateText(Registration $registration): string
    {
        $start = $registration->event->start_at;

        return $start
            ? $start->copy()->timezone(config('whatsapp.timezone', 'Asia/Kolkata'))->format('l, j F Y, g:i A')
            : 'To be announced';
    }

    private function venueText(Registration $registration): string
    {
        $event = $registration->event;

        return trim(implode(', ', array_filter([$event->venue_name, $event->venue_address]))) ?: 'To be announced';
    }

    private function passLink(Registration $registration): string
    {
        return config('whatsapp.frontend_url') . '/ticket/' . $registration->qr_token;
    }

    /**
     * Public link of the QR image, WhatsApp downloads it from here.
     */
    public function qrImageUrl(Registration $registration): string
    {
        return url('/api/registration/' . $registration->qr_token . '/qr');
    }

    public function message(Registration $registration): string
    {
        $event = $registration->event;
        $template = trim((string) $event->whatsapp_welcome_message) ?: self::DEFAULT_TEMPLATE;

        $date = $this->dateText($registration);
        $venue = $this->venueText($registration);

        $paymentNote = $registration->payment_status === Registration::PAYMENT_PENDING
            ? "Your payment is pending. Please complete it from the pass link.\n"
            : '';

        $text = str_replace(self::PLACEHOLDERS, [
            $registration->name,
            $event->name,
            $registration->registration_no ?: '-',
            $date,
            $venue,
            $this->passLink($registration),
            $paymentNote,
        ], $template);

        // Remove the empty lines left by an empty placeholder
        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }
}