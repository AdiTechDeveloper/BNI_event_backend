<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\WelcomeMessageSender;
use App\Support\EventTheme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Look of the event's public pages (colours, fonts, second logo)
 * and the WhatsApp thank-you message.
 */
class EventBrandingController extends Controller
{
    public function show(Event $event): JsonResponse
    {
        return response()->json(['data' => $this->payload($event)]);
    }

    public function update(Request $request, Event $event): JsonResponse
    {
        $hex = ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        $data = $request->validate([
            'theme' => ['nullable', 'array'],
            'theme.preset' => ['nullable', Rule::in(array_keys(EventTheme::PRESETS))],
            'theme.primary' => $hex,
            'theme.background' => $hex,
            'theme.text' => $hex,
            'theme.muted' => $hex,
            'theme.heading_font' => ['nullable', Rule::in(EventTheme::FONTS)],
            'theme.body_font' => ['nullable', Rule::in(EventTheme::FONTS)],
            'theme.heading_uppercase' => ['nullable', 'boolean'],
            'theme.partner_label' => ['nullable', 'string', 'max:60'],
            'theme.footer_text' => ['nullable', 'string', 'max:200'],
            'whatsapp_welcome_enabled' => ['sometimes', 'boolean'],
            'whatsapp_welcome_message' => ['nullable', 'string', 'max:1500'],
        ], [
            'theme.*.regex' => 'Please choose a colour like #C8102E.',
            'theme.heading_font.in' => 'Please choose a font from the list.',
            'theme.body_font.in' => 'Please choose a font from the list.',
        ]);

        $changes = [];

        if (array_key_exists('theme', $data)) {
            $theme = EventTheme::resolve($data['theme'] ?? []);
            $changes['theme'] = $theme;
        }

        if (array_key_exists('whatsapp_welcome_enabled', $data)) {
            $changes['whatsapp_welcome_enabled'] = (bool) $data['whatsapp_welcome_enabled'];
        }

        if (array_key_exists('whatsapp_welcome_message', $data)) {
            $message = trim((string) $data['whatsapp_welcome_message']);
            // The default text is not stored, so later improvements to it reach this event too
            $changes['whatsapp_welcome_message'] = $message === '' || $message === WelcomeMessageSender::DEFAULT_TEMPLATE
                ? null
                : $message;
        }

        $event->update($changes);

        return response()->json([
            'message' => 'Branding saved.',
            'data' => $this->payload($event->fresh()),
        ]);
    }

    public function updatePartnerLogo(Request $request, Event $event): JsonResponse
    {
        $request->validate([
            'partner_logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
        ], [
            'partner_logo.max' => 'The logo must be smaller than 2 MB.',
        ]);

        if ($event->partner_logo_path) {
            Storage::disk('public')->delete($event->partner_logo_path);
        }

        $event->update([
            'partner_logo_path' => $request->file('partner_logo')->store('events/logos', 'public'),
        ]);

        return response()->json([
            'message' => 'Logo saved.',
            'partner_logo_url' => $event->fresh()->partner_logo_url,
        ]);
    }

    public function removePartnerLogo(Event $event): JsonResponse
    {
        if ($event->partner_logo_path) {
            Storage::disk('public')->delete($event->partner_logo_path);
            $event->update(['partner_logo_path' => null]);
        }

        return response()->json([
            'message' => 'Logo removed.',
            'partner_logo_url' => null,
        ]);
    }

    private function payload(Event $event): array
    {
        return [
            'theme' => $event->resolvedTheme(),
            'presets' => EventTheme::PRESETS,
            'fonts' => EventTheme::FONTS,
            'logo_url' => $event->logo_url,
            'partner_logo_url' => $event->partner_logo_url,
            'whatsapp_welcome_enabled' => (bool) $event->whatsapp_welcome_enabled,
            'whatsapp_welcome_message' => $event->whatsapp_welcome_message ?: WelcomeMessageSender::DEFAULT_TEMPLATE,
            'whatsapp_default_message' => WelcomeMessageSender::DEFAULT_TEMPLATE,
            'whatsapp_placeholders' => WelcomeMessageSender::PLACEHOLDERS,
            // log = test mode (messages go to the log file), http or meta = live, off = not set up
            'whatsapp_driver' => config('whatsapp.driver'),
        ];
    }
}
