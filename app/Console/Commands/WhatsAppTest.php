<?php

namespace App\Console\Commands;

use App\Models\Registration;
use App\Services\WelcomeMessageSender;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;
use Throwable;

/**
 * php artisan whatsapp:test 9876543210
 */
class WhatsAppTest extends Command
{
    protected $signature = 'whatsapp:test {mobile : 10 digit mobile number}
        {--message= : Text to send}
        {--otp : Send the login code template instead of the thank-you template}
        {--sample : Use made-up sample values instead of the latest real registration}';

    protected $description = 'Send a test WhatsApp message with the panel set in .env';

    public function handle(WhatsAppService $whatsapp): int
    {
        // Login code and thank-you message may each use their own panel
        $kind = $this->option('otp') ? 'otp' : 'welcome';
        $driver = $whatsapp->driverFor($kind);
        $this->line('Driver for the ' . ($kind === 'otp' ? 'login code' : 'thank-you message') . ": {$driver}");

        if (! $whatsapp->isEnabled($kind)) {
            $this->error('WhatsApp is off. Set WHATSAPP_DRIVER=log, http, meta or mart2meta in .env, then run php artisan config:clear');

            return self::FAILURE;
        }

        $message = $this->option('message') ?: 'Test message from ' . config('app.name') . '. WhatsApp is working.';

        try {
            if ($driver === 'mart2meta') {
                $phone = $whatsapp->formatPhone($this->argument('mobile'));

                if ($this->option('otp')) {
                    [$template, $language] = $whatsapp->mart2metaTemplate('otp_template', 'WHATSAPP_M2M_OTP_TEMPLATE');
                    $this->line("Template: {$template} ({$language})");

                    $answer = $whatsapp->mart2metaRequest('send-template-message', [
                        'phone_number' => $phone,
                        'template_name' => $template,
                        'template_language' => $language,
                        'field_1' => '123456',
                    ]);
                } else {
                    [$template, $language] = $whatsapp->mart2metaTemplate('welcome_template', 'WHATSAPP_M2M_WELCOME_TEMPLATE');

                    // The latest real registration, so the message shows the real event, date and venue
                    $latest = $this->option('sample') ? null : Registration::with('event')->latest('id')->first();

                    if ($latest) {
                        $this->line("Values from registration {$latest->registration_no} ({$latest->event?->name})");
                    }

                    $parameters = $whatsapp->mart2metaParameters($latest ? app(WelcomeMessageSender::class)->templateValues($latest) : WelcomeMessageSender::pick([
                        'name' => 'Rahul Shah',
                        'event' => 'TRIDENT Expo & Conclave 2.0',
                        'registration_no' => 'TRI-0001',
                        'registered_on' => now()->timezone(config('whatsapp.timezone', 'Asia/Kolkata'))->format('j F Y'),
                        'event_date' => 'Sunday, 7 February 2027',
                        'date' => 'Sunday, 7 February 2027, 10:00 AM',
                        'venue' => 'To be announced, Ahmedabad',
                        'map_link' => 'To be announced',
                        'pass_link' => rtrim(config('whatsapp.frontend_url'), '/') . '/ticket/test',
                    ]));
                    $this->line("Template: {$template} ({$language})");
                    $this->line("Parameters: {$parameters}");

                    $answer = $whatsapp->mart2metaRequest('send-template', [
                        'phone_number' => $phone,
                        'template_name' => $template,
                        'template_language' => $language,
                        'template_media_type' => 'simple',
                        'parameters' => $parameters,
                        'dynamic_url_1' => '',
                        'dynamic_url_2' => '',
                        'dynamic_url_3' => '',
                    ]);
                }

                $this->line('Mart2Meta answer: ' . json_encode($answer));
            } elseif ($driver === 'meta') {
                // Meta format (Meta Cloud API, Pinbot and similar panels): approved templates only
                if ($this->option('otp')) {
                    [$template, $language] = $whatsapp->metaTemplate('otp_template', 'WHATSAPP_META_OTP_TEMPLATE');
                    $this->line("Template: {$template} ({$language}), code 123456");
                    $whatsapp->sendLoginCode($this->argument('mobile'), '123456', 'Your login code is 123456');
                } else {
                    [$template, $language] = $whatsapp->metaTemplate('welcome_template', 'WHATSAPP_META_WELCOME_TEMPLATE');
                    $latest = $this->option('sample') ? null : Registration::query()->latest('id')->first();
                    $values = $latest ? app(WelcomeMessageSender::class)->templateValues($latest) : ['Test User', 'TRI-0001', 'Test User', now()->format('j F Y')];

                    $this->line("Template: {$template} ({$language})");
                    $this->line('Values: ' . implode(' | ', array_map('strval', $values)));
                    $whatsapp->sendWelcome($this->argument('mobile'), $values, $message);
                }
            } else {
                $whatsapp->send($this->argument('mobile'), $message);
            }
        } catch (Throwable $e) {
            $this->error('Not sent: ' . $e->getMessage());
            $this->line('The panel answer is in storage/logs/laravel.log');

            return self::FAILURE;
        }

        $this->info($driver === 'log'
            ? 'Test mode: nothing was sent. The message is written in storage/logs/laravel.log'
            : 'Sent to ' . $whatsapp->formatPhone($this->argument('mobile')) . '. Check WhatsApp on that phone.');

        return self::SUCCESS;
    }
}