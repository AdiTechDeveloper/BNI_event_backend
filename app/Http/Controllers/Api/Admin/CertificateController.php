<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\CertificateGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CertificateController extends Controller
{
    public function __construct(private CertificateGenerator $generator)
    {
    }

    /**
     * Current template, settings and release status of the event's certificate.
     */
    public function show(Event $event): JsonResponse
    {
        return response()->json(['data' => $this->payload($event)]);
    }

    /**
     * Upload a template and/or change the name position and style.
     * POST, not PUT, because the request can contain a file.
     */
    public function update(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            'template' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png',
                'max:5120',
                'dimensions:min_width=600,max_width=4000,max_height=4000',
            ],
            'x' => ['nullable', 'numeric', 'between:0,100'],
            'y' => ['nullable', 'numeric', 'between:0,100'],
            'font_size' => ['nullable', 'integer', 'between:10,300'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'align' => ['nullable', Rule::in(['left', 'center', 'right'])],
            'max_width' => ['nullable', 'numeric', 'between:10,100'],
            'font' => ['nullable', Rule::in(array_keys(CertificateGenerator::FONTS))],
            'require_scan' => ['nullable', 'boolean'],
        ], [
            'template.dimensions' => 'The template must be at least 600 pixels wide and at most 4000 pixels on each side.',
            'color.regex' => 'The colour must be a hex code like #1F2937.',
        ]);

        if (! $request->hasFile('template') && ! $event->certificate_template_path) {
            return response()->json([
                'message' => 'Please upload a certificate template image first.',
                'errors' => ['template' => ['Please upload a certificate template image first.']],
            ], 422);
        }

        $updates = [];

        if ($request->hasFile('template')) {
            $oldPath = $event->certificate_template_path;
            $updates['certificate_template_path'] = $request->file('template')
                ->store('certificate-templates', 'public');

            if ($oldPath) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        // Only the settings that were sent are changed, the rest keep their old values
        $settings = CertificateGenerator::settingsFor($event);

        foreach (['x', 'y', 'max_width'] as $key) {
            if ($request->filled($key)) {
                $settings[$key] = round((float) $data[$key], 2);
            }
        }

        if ($request->filled('font_size')) {
            $settings['font_size'] = (int) $data['font_size'];
        }

        foreach (['color', 'align', 'font'] as $key) {
            if ($request->filled($key)) {
                $settings[$key] = $key === 'color' ? strtoupper($data[$key]) : $data[$key];
            }
        }

        if ($request->has('require_scan')) {
            $settings['require_scan'] = $request->boolean('require_scan');
        }

        $updates['certificate_settings'] = $settings;
        $event->update($updates);

        return response()->json([
            'message' => 'Certificate settings saved.',
            'data' => $this->payload($event->fresh()),
        ]);
    }

    /**
     * Returns a sample certificate as a PNG image, so the admin can check the position.
     */
    public function preview(Request $request, Event $event): Response|JsonResponse
    {
        $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        if (! $event->certificate_template_path) {
            return response()->json([
                'message' => 'Please upload a certificate template image first.',
            ], 422);
        }

        $png = $this->generator->render($event, $request->input('name') ?: 'Sample Attendee Name');

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Turn attendee downloads on or off.
     */
    public function release(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            'released' => ['required', 'boolean'],
        ]);

        $released = (bool) $data['released'];

        if ($released && ! $event->certificate_template_path) {
            return response()->json([
                'message' => 'Please upload a certificate template before releasing certificates.',
            ], 422);
        }

        $event->update(['certificate_released' => $released]);

        return response()->json([
            'message' => $released
                ? 'Certificates are now available to attendees.'
                : 'Certificates are now hidden from attendees.',
            'data' => $this->payload($event->fresh()),
        ]);
    }

    private function payload(Event $event): array
    {
        return [
            'event_id' => $event->id,
            'template_url' => $event->certificate_template_url,
            'settings' => CertificateGenerator::settingsFor($event),
            'released' => (bool) $event->certificate_released,
            'fonts' => array_keys(CertificateGenerator::FONTS),
        ];
    }
}