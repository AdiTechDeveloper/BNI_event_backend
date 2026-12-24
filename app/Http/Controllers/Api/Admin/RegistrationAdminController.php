<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CheckpointScan;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\Registration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RegistrationAdminController extends Controller
{
    /**
     * Dashboard numbers for one event.
     */
    public function stats(Event $event): JsonResponse
    {
        $base = fn () => Registration::where('event_id', $event->id);

        // Count and amount per payment status
        $payments = $base()
            ->selectRaw('payment_status, COUNT(*) as total, COALESCE(SUM(payment_amount), 0) as amount')
            ->groupBy('payment_status')
            ->get()
            ->keyBy('payment_status');

        $paymentBlock = function (string $status) use ($payments): array {
            $row = $payments->get($status);

            return [
                'count' => (int) ($row->total ?? 0),
                'amount' => (float) ($row->amount ?? 0),
            ];
        };

        // City-wise count, empty cities are grouped together
        $cities = $base()
            ->selectRaw("COALESCE(NULLIF(city, ''), 'Not provided') as city, COUNT(*) as total")
            ->groupByRaw("COALESCE(NULLIF(city, ''), 'Not provided')")
            ->orderByDesc('total')
            ->limit(50)
            ->get()
            ->map(fn ($row) => ['city' => $row->city, 'count' => (int) $row->total])
            ->values();

        // Registrations per day for the last 14 days, missing days are shown as 0
        $from = now()->subDays(13)->startOfDay();
        $perDay = $base()
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $daily = [];
        for ($i = 0; $i < 14; $i++) {
            $date = $from->copy()->addDays($i)->toDateString();
            $daily[] = ['date' => $date, 'count' => (int) $perDay->get($date, 0)];
        }

        $pending = $paymentBlock(Registration::PAYMENT_PENDING);

        return response()->json([
            'total_registrations' => $base()->count(),
            'today' => $base()->whereDate('created_at', today())->count(),
            'qr_sent' => $base()->whereNotNull('qr_sent_at')->count(),
            'qr_pending' => $base()->whereNull('qr_sent_at')->count(),
            'payments' => [
                'is_paid' => $event->is_paid,
                'fee_amount' => $event->fee_amount,
                'verified' => $paymentBlock(Registration::PAYMENT_VERIFIED),
                'pending' => $pending,
                'rejected' => $paymentBlock(Registration::PAYMENT_REJECTED),
                // Registrations whose payment screenshot still has to be checked
                'remaining_to_verify' => $pending['count'],
            ],
            'scans' => [
                // Every scan recorded for this event's registrations
                'total' => CheckpointScan::whereHas(
                    'registration',
                    fn (Builder $q) => $q->where('event_id', $event->id)
                )->count(),
                // People who were scanned at least once
                'attended' => $base()->whereHas('scans')->count(),
            ],
            'cities' => $cities,
            'daily' => $daily,
        ]);
    }

    /**
     * Paginated list with search, filters and sorting.
     *
     * Custom field filters use the f parameter, for example ?f[t_shirt_size]=M
     */
    public function index(Request $request, Event $event): JsonResponse
    {
        $this->validateFilters($request);

        $registrations = $this->filteredQuery($request, $event)
            ->withCount('scans')
            ->orderBy($request->input('sort_by', 'id'), $request->input('sort_dir', 'desc'))
            ->paginate($request->integer('per_page', 15));

        return response()->json($registrations);
    }

    /**
     * One registration with readable custom answers and its scan history.
     */
    public function show(Event $event, Registration $registration): JsonResponse
    {
        abort_unless($registration->event_id === $event->id, 404);

        $scans = CheckpointScan::with(['checkpoint:id,name', 'scanner:id,name'])
            ->where('registration_id', $registration->id)
            ->orderBy('scanned_at')
            ->get()
            ->map(fn (CheckpointScan $scan) => [
                'id' => $scan->id,
                'checkpoint' => $scan->checkpoint?->name,
                'scanned_by' => $scan->scanner?->name,
                'scanned_at' => $scan->scanned_at,
            ]);

        return response()->json([
            'data' => $registration,
            'answers_display' => $this->displayAnswers($event, $registration),
            'scans' => $scans,
        ]);
    }

    /**
     * Delete a registration together with its uploaded files.
     */
    public function destroy(Event $event, Registration $registration): JsonResponse
    {
        abort_unless($registration->event_id === $event->id, 404);

        $paths = array_filter([
            $registration->photo_path,
            $registration->payment_screenshot_path,
        ]);

        // Files uploaded through custom file fields
        $fileFields = $event->formFields()
            ->where('is_system', false)
            ->where('type', 'file')
            ->pluck('field_key');

        foreach ($fileFields as $key) {
            if (! empty($registration->answers[$key])) {
                $paths[] = $registration->answers[$key];
            }
        }

        $registration->delete();

        Storage::disk('public')->delete($paths);

        return response()->json(['message' => 'Registration deleted successfully.']);
    }

    /**
     * Download the (filtered) list as a CSV file. Opens directly in Excel.
     * Custom fields of the event become extra columns.
     */
    public function export(Request $request, Event $event): StreamedResponse
    {
        $this->validateFilters($request);

        $customFields = $event->formFields()->where('is_system', false)->get();
        $query = $this->filteredQuery($request, $event)->withCount('scans')->orderBy('id');
        $fileName = Str::slug($event->name) . '-registrations-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($query, $customFields) {
            $out = fopen('php://output', 'w');

            // UTF-8 BOM, so Excel shows non-English names correctly
            fwrite($out, "\xEF\xBB\xBF");

            $header = ['ID', 'Name', 'Mobile', 'Email', 'City'];
            foreach ($customFields as $field) {
                $header[] = $field->label;
            }
            array_push(
                $header,
                'Payment Status',
                'Payment Amount',
                'Checkpoints Scanned',
                'QR Sent At',
                'Registered At'
            );
            fputcsv($out, $header);

            // chunkById keeps memory usage low even with thousands of rows
            $query->chunkById(500, function ($rows) use ($out, $customFields) {
                foreach ($rows as $row) {
                    $answers = $row->answers ?? [];

                    $line = [$row->id, $row->name, $row->mobile, $row->email, $row->city];

                    foreach ($customFields as $field) {
                        $line[] = $this->csvAnswer($field, $answers[$field->field_key] ?? null);
                    }

                    array_push(
                        $line,
                        $row->payment_status,
                        $row->payment_amount,
                        $row->scans_count,
                        $row->qr_sent_at?->format('Y-m-d H:i:s'),
                        $row->created_at->format('Y-m-d H:i:s')
                    );

                    fputcsv($out, array_map(fn ($cell) => $this->safeCell($cell), $line));
                }
            });

            fclose($out);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Validate the filter, sort and paging parameters shared by the list and the export.
     */
    private function validateFilters(Request $request): void
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'payment_status' => ['nullable', 'in:not_required,pending,verified,rejected'],
            'qr_sent' => ['nullable', 'in:yes,no'],
            'scanned' => ['nullable', 'in:yes,no'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'f' => ['nullable', 'array'],
            'f.*' => ['nullable', 'max:100'],
            'sort_by' => ['nullable', 'in:id,name,city,created_at,payment_status'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }

    /**
     * Shared by the list and the export, so both use the same filters.
     */
    private function filteredQuery(Request $request, Event $event): Builder
    {
        $query = Registration::query()
            ->where('event_id', $event->id)
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $term = '%' . $request->input('search') . '%';
                $q->where(function (Builder $q) use ($term) {
                    $q->where('name', 'like', $term)
                        ->orWhere('mobile', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->when($request->filled('city'), fn (Builder $q) => $q->where('city', $request->input('city')))
            ->when($request->filled('payment_status'), fn (Builder $q) => $q->where('payment_status', $request->input('payment_status')))
            ->when($request->input('qr_sent') === 'yes', fn (Builder $q) => $q->whereNotNull('qr_sent_at'))
            ->when($request->input('qr_sent') === 'no', fn (Builder $q) => $q->whereNull('qr_sent_at'))
            ->when($request->input('scanned') === 'yes', fn (Builder $q) => $q->whereHas('scans'))
            ->when($request->input('scanned') === 'no', fn (Builder $q) => $q->whereDoesntHave('scans'))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('created_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('created_at', '<=', $request->input('to')));

        // Filters on custom form fields. Only keys that exist in this event's form are accepted,
        // so nothing the user types can ever become part of a query path.
        $fieldTypes = $event->formFields()->where('is_system', false)->pluck('type', 'field_key');

        foreach ((array) $request->input('f', []) as $key => $value) {
            if (! $fieldTypes->has($key)) {
                throw ValidationException::withMessages([
                    'f' => ['Unknown form field: ' . $key . '.'],
                ]);
            }

            if ($value === null || $value === '') {
                continue;
            }

            if ($fieldTypes->get($key) === 'checkbox') {
                $query->whereJsonContains('answers->' . $key, $value);
            } else {
                $query->where('answers->' . $key, $value);
            }
        }

        return $query;
    }

    /**
     * Custom answers with their labels, ready to show on the detail screen.
     */
    private function displayAnswers(Event $event, Registration $registration): array
    {
        $answers = $registration->answers ?? [];

        return $event->formFields()
            ->where('is_system', false)
            ->get()
            ->map(function (EventFormField $field) use ($answers) {
                $value = $answers[$field->field_key] ?? null;

                // Uploaded files are stored as paths, send a URL instead
                if ($field->type === 'file' && $value) {
                    $value = Storage::disk('public')->url($value);
                }

                return [
                    'key' => $field->field_key,
                    'label' => $field->label,
                    'type' => $field->type,
                    'value' => $value,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * One custom answer as plain text for the CSV.
     */
    private function csvAnswer(EventFormField $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_array($value)) {
            return implode(', ', $value);
        }

        if ($field->type === 'file') {
            return Storage::disk('public')->url($value);
        }

        return $value;
    }

    /**
     * Stop spreadsheet formulas: a text cell that starts with = + - @ is shown as plain text.
     */
    private function safeCell(mixed $cell): mixed
    {
        if (is_string($cell) && $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $cell;
        }

        return $cell;
    }
}