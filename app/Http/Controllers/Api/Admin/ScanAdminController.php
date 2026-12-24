<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CheckpointScan;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Scan log of one event: who was scanned, at which checkpoint, by whom and when.
 */
class ScanAdminController extends Controller
{
    public function index(Request $request, Event $event): JsonResponse
    {
        $request->validate([
            'checkpoint_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = CheckpointScan::query()
            ->with([
                'registration:id,event_id,registration_no,name,mobile,email,city',
                'checkpoint:id,event_id,name',
                'scanner:id,name',
            ])
            // Only scans of this event's checkpoints
            ->whereHas('checkpoint', fn (Builder $q) => $q->where('event_id', $event->id))
            ->when($request->filled('checkpoint_id'), fn (Builder $q) => $q->where('checkpoint_id', $request->integer('checkpoint_id')))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $term = '%' . $request->input('search') . '%';
                $q->whereHas('registration', function (Builder $r) use ($term) {
                    $r->where('name', 'like', $term)
                        ->orWhere('mobile', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('registration_no', 'like', $term);
                });
            })
            ->orderByDesc('scanned_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        $page->through(fn (CheckpointScan $scan) => [
            'id' => $scan->id,
            'scanned_at' => $scan->scanned_at,
            'checkpoint_id' => $scan->checkpoint_id,
            'checkpoint' => $scan->checkpoint ? [
                'id' => $scan->checkpoint->id,
                'name' => $scan->checkpoint->name,
            ] : null,
            'registration' => $scan->registration ? [
                'id' => $scan->registration->id,
                'registration_no' => $scan->registration->registration_no,
                'name' => $scan->registration->name,
                'mobile' => $scan->registration->mobile,
                'email' => $scan->registration->email,
                'city' => $scan->registration->city,
            ] : null,
            'scanner' => $scan->scanner ? [
                'id' => $scan->scanner->id,
                'name' => $scan->scanner->name,
            ] : null,
        ]);

        return response()->json($page);
    }

    /**
     * Removes a wrong scan, so the QR code can be scanned at that checkpoint again.
     * The route allows this only for admins and the super admin.
     */
    public function destroy(Event $event, CheckpointScan $scan): JsonResponse
    {
        $scan->loadMissing('checkpoint:id,event_id');

        abort_if((int) $scan->checkpoint?->event_id !== (int) $event->id, 404, 'Scan not found.');

        $scan->delete();

        return response()->json([
            'message' => 'Scan removed.',
        ]);
    }
}
