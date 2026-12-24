<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    /**
     * Events the logged in user can manage (super admin sees all).
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $events = Event::accessibleBy($request->user())
            ->withCount('admins')
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%' . $request->input('search') . '%'))
            ->orderByDesc('start_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json($events);
    }

    /**
     * Create an event (super admin only, enforced in the route).
     * Send the request as form-data because of the banner and brochure files.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules($request));

        $payload = $this->payload($request, $data);
        $this->handleFiles($request, $payload);

        $event = Event::create($payload);

        return response()->json([
            'message' => 'Event created successfully.',
            'data' => $event->load('admins:id,name,email'),
        ], 201);
    }

    /**
     * Show one event with its admins.
     */
    public function show(Event $event): JsonResponse
    {
        return response()->json([
            'data' => $event->load('admins:id,name,email'),
        ]);
    }

    /**
     * Update an event. Send the complete form again, not only the changed fields.
     * This is a POST route because PHP does not read uploaded files on PUT requests.
     */
    public function update(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate($this->rules($request, $event));

        $payload = $this->payload($request, $data, $event);
        $this->handleFiles($request, $payload, $event);

        $event->update($payload);

        return response()->json([
            'message' => 'Event updated successfully.',
            'data' => $event->fresh()->load('admins:id,name,email'),
        ]);
    }

    /**
     * Delete an event (super admin only, enforced in the route).
     */
    public function destroy(Event $event): JsonResponse
    {
        foreach (['banner_path', 'brochure_path'] as $column) {
            if ($event->{$column}) {
                Storage::disk('public')->delete($event->{$column});
            }
        }

        $event->delete();

        return response()->json(['message' => 'Event deleted successfully.']);
    }

    /**
     * Replace the list of admins who can manage this event (super admin only).
     * Send an empty array to remove everyone.
     */
    public function assignAdmins(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            'admin_ids' => ['present', 'array'],
            'admin_ids.*' => ['integer', 'distinct'],
        ]);

        $adminIds = $data['admin_ids'];

        // Only users with the admin role can be assigned
        $validIds = User::role('admin')->whereIn('id', $adminIds)->pluck('id')->all();

        if (count($validIds) !== count($adminIds)) {
            throw ValidationException::withMessages([
                'admin_ids' => ['One or more selected users are not valid admins.'],
            ]);
        }

        $event->admins()->sync($validIds);

        return response()->json([
            'message' => 'Event admins updated successfully.',
            'data' => $event->load('admins:id,name,email'),
        ]);
    }

    /**
     * Validation rules shared by create and update.
     * For form-data requests send booleans as 1 or 0.
     */
    private function rules(Request $request, ?Event $event = null): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'slug' => ['nullable', 'alpha_dash', 'max:150', Rule::unique('events', 'slug')->ignore($event?->id)],
            'short_description' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],

            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after_or_equal:start_at'],

            'venue_name' => ['nullable', 'string', 'max:150'],
            'venue_address' => ['nullable', 'string', 'max:255'],
            'map_url' => ['nullable', 'url', 'max:500'],

            'is_published' => ['nullable', 'boolean'],
            'registration_open' => ['nullable', 'boolean'],
            'registration_deadline' => ['nullable', 'date', 'before_or_equal:end_at'],

            'is_paid' => ['nullable', 'boolean'],
            'fee_amount' => [
                Rule::requiredIf(fn () => $request->boolean('is_paid')),
                'nullable', 'numeric', 'min:1', 'max:9999999',
            ],
            'payment_upi_id' => ['nullable', 'string', 'max:100'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],

            'certificate_released' => ['nullable', 'boolean'],

            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'brochure' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'remove_banner' => ['nullable', 'boolean'],
            'remove_brochure' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Turn the validated input into the columns that are saved.
     */
    private function payload(Request $request, array $data, ?Event $event = null): array
    {
        $isPaid = $this->flag($request, 'is_paid', $event?->is_paid ?? false);

        return [
            'name' => $data['name'],
            'slug' => ! empty($data['slug'])
                ? $data['slug']
                : ($event?->slug ?? Event::uniqueSlug($data['name'])),
            'short_description' => $data['short_description'] ?? null,
            'description' => $data['description'] ?? null,
            'start_at' => $data['start_at'],
            'end_at' => $data['end_at'],
            'venue_name' => $data['venue_name'] ?? null,
            'venue_address' => $data['venue_address'] ?? null,
            'map_url' => $data['map_url'] ?? null,
            'is_published' => $this->flag($request, 'is_published', $event?->is_published ?? false),
            'registration_open' => $this->flag($request, 'registration_open', $event?->registration_open ?? true),
            'registration_deadline' => $data['registration_deadline'] ?? null,
            'is_paid' => $isPaid,
            // Payment details are cleared when the event is free
            'fee_amount' => $isPaid ? ($data['fee_amount'] ?? null) : null,
            'payment_upi_id' => $isPaid ? ($data['payment_upi_id'] ?? null) : null,
            'payment_instructions' => $isPaid ? ($data['payment_instructions'] ?? null) : null,
            'certificate_released' => $this->flag($request, 'certificate_released', $event?->certificate_released ?? false),
        ];
    }

    /**
     * Save new files, delete replaced or removed ones.
     */
    private function handleFiles(Request $request, array &$payload, ?Event $event = null): void
    {
        $folders = [
            'banner' => 'events/banners',
            'brochure' => 'events/brochures',
        ];

        foreach ($folders as $field => $folder) {
            $column = $field . '_path';

            if ($request->hasFile($field)) {
                if ($event?->{$column}) {
                    Storage::disk('public')->delete($event->{$column});
                }
                $payload[$column] = $request->file($field)->store($folder, 'public');
            } elseif ($event && $request->boolean('remove_' . $field)) {
                if ($event->{$column}) {
                    Storage::disk('public')->delete($event->{$column});
                }
                $payload[$column] = null;
            }
        }
    }

    /**
     * Read a boolean from the request, or fall back to a default when it was not sent.
     */
    private function flag(Request $request, string $key, bool $default): bool
    {
        return $request->has($key) ? $request->boolean($key) : $default;
    }
}