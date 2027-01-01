<?php

namespace App\Mail;

use App\Models\Registration;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * "Registration confirmed" email with the entry QR code placed inside the email
 * (as an inline picture, so it shows in Gmail and needs no public link).
 */
class RegistrationConfirmed extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Registration $registration)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Registration confirmed: ' . ($this->registration->event?->name ?? 'your event') . ' | ' . $this->registration->registration_no,
        );
    }

    public function content(): Content
    {
        $registration = $this->registration->loadMissing('event');
        $event = $registration->event;
        $timezone = config('whatsapp.timezone', 'Asia/Kolkata');
        $start = $event?->start_at ? Carbon::parse($event->start_at)->timezone($timezone) : null;

        $venueName = trim((string) $event?->venue_name);
        $venueAddress = trim((string) $event?->venue_address);
        $venueQuery = trim($venueName . ' ' . $venueAddress);

        $calendarDates = $start ? $start->format('Ymd') . '/' . $start->copy()->addDay()->format('Ymd') : null;

        return new Content(
            view: 'emails.registration-confirmed',
            text: 'emails.registration-confirmed-text',
            with: [
                'name' => $registration->name,
                'regNo' => $registration->registration_no,
                'eventName' => $event?->name ?? 'the event',
                'dayName' => $start?->format('l'),
                'dateText' => $start?->format('j F Y'),
                'venueName' => $venueName ?: 'To be announced',
                'venueAddress' => $venueAddress,
                'mapUrl' => $event?->map_url ?: 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($venueQuery ?: 'Ahmedabad'),
                'calendarUrl' => $calendarDates
                    ? 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=' . rawurlencode($event->name)
                        . '&dates=' . $calendarDates . '&location=' . rawurlencode(trim($venueName . ', ' . $venueAddress, ', '))
                    : null,
                'passUrl' => rtrim((string) config('whatsapp.frontend_url'), '/') . '/ticket/' . $registration->qr_token,
                // 480 px, black on white, with a white margin, as a real PNG inside the email
                'qrPng' => $registration->qrPngBinary(480),
                'assetUrl' => config('confirmation_email.asset_url'),
                'supportPhone' => config('confirmation_email.support_phone'),
                'supportDigits' => preg_replace('/\D/', '', (string) config('confirmation_email.support_phone')),
                'teamName' => config('confirmation_email.team_name'),
            ],
        );
    }
}