<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventMember;
use App\Support\MemberCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Member list of an event and the "Are you a member?" settings of its registration form.
 */
class EventMemberController extends Controller
{
    public function settings(Event $event): JsonResponse
    {
        return response()->json([
            'data' => MemberCheck::settings($event),
            'members_count' => EventMember::where('event_id', $event->id)->count(),
        ]);
    }

    public function updateSettings(Request $request, Event $event): JsonResponse
    {
        $keys = $event->formFields()->pluck('field_key')->all();

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'question' => ['required', 'string', 'min:5', 'max:120'],
            'hide_fields' => ['nullable', 'array'],
            'hide_fields.*' => ['string', Rule::in($keys), Rule::notIn(['name', 'mobile'])],
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:150'],
        ], [
            'question.required' => 'Please write the question shown at the top of the form.',
            'hide_fields.*.not_in' => 'Name and mobile number are always shown.',
        ]);

        $hidden = array_values(array_unique($data['hide_fields'] ?? []));

        // Only keep fixed answers for questions that are hidden
        $answers = collect($data['answers'] ?? [])
            ->only($hidden)
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->map(fn ($value) => trim($value))
            ->all();

        MemberCheck::save($event, [
            'enabled' => (bool) $data['enabled'],
            'question' => trim($data['question']),
            'hide_fields' => $hidden,
            'answers' => $answers,
        ]);

        return response()->json([
            'message' => 'Member settings saved.',
            'data' => MemberCheck::settings($event->refresh()),
        ]);
    }

    public function index(Request $request, Event $event): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $members = EventMember::where('event_id', $event->id)
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->input('search') . '%';
                $q->where(fn ($q) => $q->where('name', 'like', $term)
                    ->orWhere('mobile', 'like', $term)
                    ->orWhere('company', 'like', $term)
                    ->orWhere('city', 'like', $term));
            })
            ->orderBy('name')
            ->paginate($request->integer('per_page', 25))
            ->through(fn (EventMember $member) => $member->toAdminArray());

        return response()->json($members);
    }

    public function store(Request $request, Event $event): JsonResponse
    {
        $data = $this->validated($request, $event);
        $member = EventMember::create(['event_id' => $event->id] + $data);

        return response()->json(['message' => 'Member added.', 'data' => $member->toAdminArray()], 201);
    }

    public function update(Request $request, Event $event, EventMember $member): JsonResponse
    {
        abort_unless($member->event_id === $event->id, 404);

        $member->update($this->validated($request, $event, $member));

        return response()->json(['message' => 'Member updated.', 'data' => $member->toAdminArray()]);
    }

    public function destroy(Event $event, EventMember $member): JsonResponse
    {
        abort_unless($member->event_id === $event->id, 404);

        $member->delete();

        return response()->json(['message' => 'Member removed.']);
    }

    public function destroyAll(Event $event): JsonResponse
    {
        $count = EventMember::where('event_id', $event->id)->delete();

        return response()->json(['message' => "{$count} members removed."]);
    }

    /**
     * Rows read from an Excel file in the browser.
     * A member whose mobile number is already in the list is updated, the rest are added.
     */
    public function import(Request $request, Event $event): JsonResponse
    {
        $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:2000'],
            'rows.*.name' => ['nullable', 'string', 'max:150'],
            'rows.*.mobile' => ['nullable'],
            'rows.*.company' => ['nullable', 'string', 'max:150'],
            'rows.*.city' => ['nullable', 'string', 'max:80'],
            'rows.*.email' => ['nullable', 'string', 'max:150'],
        ], [
            'rows.required' => 'The file has no member rows.',
            'rows.max' => 'Please import up to 2000 members at a time.',
        ]);

        $added = 0;
        $updated = 0;
        $skipped = [];

        DB::transaction(function () use ($request, $event, &$added, &$updated, &$skipped) {
            foreach ($request->input('rows') as $index => $row) {
                $line = $index + 2; // row 1 is the header in Excel
                $name = MemberCheck::niceName($row['name'] ?? null);
                $mobile = MemberCheck::mobile($row['mobile'] ?? null);

                if (! $name || ! $mobile) {
                    $skipped[] = "Row {$line}: " . (! $name ? 'name is missing' : 'mobile number is not a valid 10 digit number');
                    continue;
                }

                $email = trim((string) ($row['email'] ?? ''));

                $member = EventMember::firstOrNew(['event_id' => $event->id, 'mobile' => $mobile]);
                $member->fill([
                    'name' => mb_substr($name, 0, 100),
                    'company' => trim((string) ($row['company'] ?? '')) ?: null,
                    'city' => MemberCheck::niceName($row['city'] ?? null),
                    'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null,
                ]);

                $member->exists ? $updated++ : $added++;
                $member->save();
            }
        });

        return response()->json([
            'message' => "{$added} members added, {$updated} updated" . ($skipped ? ', ' . count($skipped) . ' rows skipped.' : '.'),
            'added' => $added,
            'updated' => $updated,
            'skipped' => array_slice($skipped, 0, 50),
        ]);
    }

    private function validated(Request $request, Event $event, ?EventMember $member = null): array
    {
        $request->merge(['mobile' => MemberCheck::mobile($request->input('mobile')) ?? $request->input('mobile')]);

        $unique = Rule::unique('event_members', 'mobile')->where('event_id', $event->id);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/', $member ? $unique->ignore($member->id) : $unique],
            'company' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
        ], [
            'mobile.regex' => 'Enter a valid 10 digit Indian mobile number.',
            'mobile.unique' => 'A member with this mobile number is already in the list.',
        ]);

        $data['name'] = MemberCheck::niceName($data['name']);
        $data['city'] = MemberCheck::niceName($data['city'] ?? null);
        $data['company'] = trim((string) ($data['company'] ?? '')) ?: null;
        $data['email'] = ! empty($data['email']) ? strtolower($data['email']) : null;

        return $data;
    }
}
