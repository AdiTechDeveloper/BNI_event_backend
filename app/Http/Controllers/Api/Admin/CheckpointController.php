<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Checkpoint;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckpointController extends Controller
{
    /**
     * Checkpoints of one event with their staff and scan counts.
     */
    public function index(Event $event): JsonResponse
    {
        $checkpoints = Checkpoint::where('event_id', $event->id)
            ->with('staff')
            ->withCount('scans')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Checkpoint $checkpoint) => $this->format($checkpoint));

        return response()->json(['data' => $checkpoints]);
    }

    /**
     * Dashboard numbers: total checkpoints and how many people were scanned at each one.
     */
    public function stats(Event $event): JsonResponse
    {
        $checkpoints = Checkpoint::where('event_id', $event->id)
            ->withCount('scans')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $registrations = Registration::where('event_id', $event->id)->count();

        return response()->json([
            'total_checkpoints' => $checkpoints->count(),
            'active_checkpoints' => $checkpoints->where('is_active', true)->count(),
            'total_scans' => (int) $checkpoints->sum('scans_count'),
            'total_registrations' => $registrations,
            'checkpoints' => $checkpoints->map(fn (Checkpoint $checkpoint) => [
                'id' => $checkpoint->id,
                'name' => $checkpoint->name,
                'is_active' => $checkpoint->is_active,
                'scan_count' => $checkpoint->scans_count,
                // Share of registered people who were scanned here
                'scan_percent' => $registrations > 0
                    ? round($checkpoint->scans_count / $registrations * 100, 1)
                    : 0,
            ])->values(),
        ]);
    }

    /**
     * Create a checkpoint in this event.
     */
    public function store(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate($this->rules($event), $this->messages());

        $checkpoint = Checkpoint::create([
            'event_id' => $event->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json([
            'message' => 'Checkpoint created successfully.',
            'data' => $this->format($this->loadDetails($checkpoint)),
        ], 201);
    }

    /**
     * Show one checkpoint.
     */
    public function show(Event $event, Checkpoint $checkpoint): JsonResponse
    {
        $this->assertBelongsToEvent($event, $checkpoint);

        return response()->json(['data' => $this->format($this->loadDetails($checkpoint))]);
    }

    /**
     * Update a checkpoint.
     */
    public function update(Request $request, Event $event, Checkpoint $checkpoint): JsonResponse
    {
        $this->assertBelongsToEvent($event, $checkpoint);

        $data = $request->validate($this->rules($event, $checkpoint), $this->messages());

        $checkpoint->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? $checkpoint->sort_order,
            'is_active' => $data['is_active'] ?? $checkpoint->is_active,
        ]);

        return response()->json([
            'message' => 'Checkpoint updated successfully.',
            'data' => $this->format($this->loadDetails($checkpoint)),
        ]);
    }

    /**
     * Delete a checkpoint. Not allowed once it has scan records.
     */
    public function destroy(Event $event, Checkpoint $checkpoint): JsonResponse
    {
        $this->assertBelongsToEvent($event, $checkpoint);

        if ($checkpoint->scans()->exists()) {
            throw ValidationException::withMessages([
                'checkpoint' => ['This checkpoint already has scan records and cannot be deleted. Mark it as inactive instead.'],
            ]);
        }

        $checkpoint->delete();

        return response()->json(['message' => 'Checkpoint deleted successfully.']);
    }

    /**
     * Replace the list of staff members assigned to a checkpoint.
     * Only staff who belong to this event can be assigned.
     * Send an empty array to remove everyone.
     */
    public function assignStaff(Request $request, Event $event, Checkpoint $checkpoint): JsonResponse
    {
        $this->assertBelongsToEvent($event, $checkpoint);

        $data = $request->validate([
            'staff_ids' => ['present', 'array'],
            'staff_ids.*' => ['integer', 'distinct'],
        ]);

        $staffIds = $data['staff_ids'];

        $validIds = User::role('staff')
            ->whereIn('id', $staffIds)
            ->whereHas('events', fn ($q) => $q->where('events.id', $event->id))
            ->pluck('id')
            ->all();

        if (count($validIds) !== count($staffIds)) {
            throw ValidationException::withMessages([
                'staff_ids' => ['One or more selected users are not staff members of this event.'],
            ]);
        }

        $checkpoint->staff()->sync($validIds);

        return response()->json([
            'message' => 'Staff assigned successfully.',
            'data' => $this->format($this->loadDetails($checkpoint)),
        ]);
    }

    private function assertBelongsToEvent(Event $event, Checkpoint $checkpoint): void
    {
        abort_unless($checkpoint->event_id === $event->id, 404);
    }

    private function rules(Event $event, ?Checkpoint $checkpoint = null): array
    {
        return [
            'name' => [
                'required', 'string', 'min:2', 'max:100',
                Rule::unique('checkpoints', 'name')
                    ->where('event_id', $event->id)
                    ->ignore($checkpoint?->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Load the staff list and the scan count.
     */
    private function loadDetails(Checkpoint $checkpoint): Checkpoint
    {
        return $checkpoint->load('staff')->loadCount('scans');
    }

    /**
     * Shape of the checkpoint data sent to the frontend.
     */
    private function format(Checkpoint $checkpoint): array
    {
        return [
            'id' => $checkpoint->id,
            'event_id' => $checkpoint->event_id,
            'name' => $checkpoint->name,
            'description' => $checkpoint->description,
            'sort_order' => $checkpoint->sort_order,
            'is_active' => $checkpoint->is_active,
            'scan_count' => $checkpoint->scans_count ?? 0,
            'staff_count' => $checkpoint->staff->count(),
            'staff' => $checkpoint->staff->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
            ])->values(),
        ];
    }

    private function messages(): array
    {
        return [
            'name.unique' => 'A checkpoint with this name already exists in this event.',
        ];
    }
}