<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventFormField;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EventFormFieldController extends Controller
{
    /**
     * Name and mobile are always on the form and always required:
     * the pass, the WhatsApp messages and the mobile login need them.
     * Email can be optional or hidden.
     */
    private const LOCKED_KEYS = ['name', 'mobile'];

    /**
     * Built-in fields every event form starts with. They are saved in real columns
     * of the registrations table, so they can be hidden or renamed but never deleted.
     */
    private const SYSTEM_FIELDS = [
        'name' => ['label' => 'Full name', 'type' => 'text', 'is_required' => true, 'sort_order' => 10, 'settings' => null],
        'mobile' => ['label' => 'Mobile number', 'type' => 'mobile', 'is_required' => true, 'sort_order' => 20, 'settings' => null],
        'email' => ['label' => 'Email address', 'type' => 'email', 'is_required' => true, 'sort_order' => 30, 'settings' => null],
        'city' => ['label' => 'City', 'type' => 'text', 'is_required' => false, 'sort_order' => 40, 'settings' => null],
        'photo' => ['label' => 'Photo', 'type' => 'file', 'is_required' => false, 'sort_order' => 50, 'settings' => ['accept' => 'image', 'max_kb' => 2048]],
    ];

    /**
     * All fields of the event form, in display order.
     */
    public function index(Event $event): JsonResponse
    {
        $this->ensureSystemFields($event);

        return response()->json([
            'data' => $this->fieldList($event),
        ]);
    }

    /**
     * Add a custom field.
     */
    public function store(Request $request, Event $event): JsonResponse
    {
        $this->ensureSystemFields($event);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:150'],
            'field_key' => [
                'required',
                'string',
                'max:50',
                'regex:/^[a-z][a-z0-9_]*$/',
                Rule::notIn(EventFormField::RESERVED_KEYS),
                Rule::unique('event_form_fields', 'field_key')->where('event_id', $event->id),
            ],
            'type' => ['required', Rule::in(EventFormField::CUSTOM_TYPES)],
            'placeholder' => ['nullable', 'string', 'max:255'],
            'help_text' => ['nullable', 'string', 'max:255'],
            'options' => [
                Rule::requiredIf(in_array($request->input('type'), EventFormField::CHOICE_TYPES, true)),
                'nullable',
                'array',
                'min:2',
                'max:500',
            ],
            'options.*' => ['string', 'max:100', 'distinct'],
            'settings' => ['nullable', 'array'],
            'settings.accept' => ['nullable', Rule::in(['image', 'document'])],
            'settings.max_kb' => ['nullable', 'integer', 'between:100,10240'],
            'is_required' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'between:0,65000'],
        ], [
            'field_key.regex' => 'The field key must start with a small letter and use only small letters, numbers and underscores.',
            'field_key.not_in' => 'This key is reserved. Please choose another key.',
            'field_key.unique' => 'This event already has a field with this key.',
            'options.required' => 'Please add at least two options.',
            'options.min' => 'Please add at least two options.',
            'options.*.distinct' => 'Each option must be different.',
            'options.max' => 'A list can have up to 500 options.',
        ]);

        $isChoice = in_array($data['type'], EventFormField::CHOICE_TYPES, true);

        $field = EventFormField::create([
            'event_id' => $event->id,
            'field_key' => $data['field_key'],
            'label' => trim($data['label']),
            'type' => $data['type'],
            'placeholder' => $data['placeholder'] ?? null,
            'help_text' => $data['help_text'] ?? null,
            'options' => $isChoice ? array_values($data['options']) : null,
            'settings' => $data['type'] === 'file' ? $this->fileSettings($data['settings'] ?? []) : null,
            'is_required' => $data['is_required'] ?? false,
            'is_active' => $data['is_active'] ?? true,
            'is_system' => false,
            'sort_order' => $data['sort_order'] ?? ((int) $event->formFields()->max('sort_order') + 10),
        ]);

        return response()->json([
            'message' => 'Field added to the form.',
            'data' => $field->toFormArray(),
        ], 201);
    }

    /**
     * Change a field. The key and the type of built-in fields never change.
     */
    public function update(Request $request, Event $event, EventFormField $field): JsonResponse
    {
        $this->ensureFieldBelongsToEvent($event, $field);

        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => ['sometimes', Rule::in(EventFormField::CUSTOM_TYPES)],
            'placeholder' => ['sometimes', 'nullable', 'string', 'max:255'],
            'help_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'options' => ['sometimes', 'nullable', 'array', 'max:500'],
            'options.*' => ['string', 'max:100', 'distinct'],
            'settings' => ['sometimes', 'nullable', 'array'],
            'settings.accept' => ['nullable', Rule::in(['image', 'document'])],
            'settings.max_kb' => ['nullable', 'integer', 'between:100,10240'],
            'is_required' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:0,65000'],
        ], [
            'options.*.distinct' => 'Each option must be different.',
            'options.max' => 'A list can have up to 500 options.',
        ]);

        // Built-in fields keep their own type. Only City may switch between typing and a dropdown.
        if ($field->is_system) {
            $cityType = $field->field_key === 'city' && in_array($data['type'] ?? null, ['text', 'select'], true);

            if (! $cityType) {
                unset($data['type']);
            }
        }

        $type = $data['type'] ?? $field->type;
        $isChoice = in_array($type, EventFormField::CHOICE_TYPES, true);

        if ($isChoice) {
            $options = array_key_exists('options', $data) ? ($data['options'] ?? []) : ($field->options ?? []);

            if (count($options) < 2) {
                return response()->json([
                    'message' => 'Please add at least two options.',
                    'errors' => ['options' => ['Please add at least two options.']],
                ], 422);
            }

            $data['options'] = array_values($options);
        } else {
            $data['options'] = null;
        }

        if ($type === 'file') {
            $data['settings'] = $this->fileSettings($data['settings'] ?? ($field->settings ?? []));
        } elseif (! $field->is_system) {
            $data['settings'] = null;
        }

        // Name and mobile must always be on the form and required
        if (in_array($field->field_key, self::LOCKED_KEYS, true)) {
            $data['is_required'] = true;
            $data['is_active'] = true;
        }

        if (isset($data['label'])) {
            $data['label'] = trim($data['label']);
        }

        $field->update($data);

        return response()->json([
            'message' => 'Field saved.',
            'data' => $field->fresh()->toFormArray(),
        ]);
    }

    /**
     * Save a new display order. Body: { "ids": [5, 2, 9, ...] }
     */
    public function reorder(Request $request, Event $event): JsonResponse
    {
        $ids = $request->input('ids', $request->input('order', []));

        validator(['ids' => $ids], [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ])->validate();

        $ownIds = $event->formFields()->pluck('id')->all();

        if (array_diff($ids, $ownIds)) {
            return response()->json([
                'message' => 'Some fields do not belong to this event.',
            ], 422);
        }

        DB::transaction(function () use ($ids, $event) {
            foreach (array_values($ids) as $index => $id) {
                EventFormField::where('event_id', $event->id)
                    ->where('id', $id)
                    ->update(['sort_order' => ($index + 1) * 10]);
            }
        });

        return response()->json([
            'message' => 'Order saved.',
            'data' => $this->fieldList($event),
        ]);
    }

    /**
     * Delete a custom field. Answers already given stay in old registrations.
     */
    public function destroy(Event $event, EventFormField $field): JsonResponse
    {
        $this->ensureFieldBelongsToEvent($event, $field);

        if ($field->is_system) {
            return response()->json([
                'message' => 'Built-in fields cannot be deleted. You can hide them instead.',
            ], 422);
        }

        $field->delete();

        return response()->json([
            'message' => 'Field removed.',
        ]);
    }

    /**
     * Creates any built-in field the event does not have yet.
     * Events created before the form builder existed get them here.
     */
    private function ensureSystemFields(Event $event): void
    {
        $existing = $event->formFields()->pluck('field_key')->all();

        foreach (self::SYSTEM_FIELDS as $key => $definition) {
            if (in_array($key, $existing, true)) {
                continue;
            }

            EventFormField::create([
                'event_id' => $event->id,
                'field_key' => $key,
                'label' => $definition['label'],
                'type' => $definition['type'],
                'settings' => $definition['settings'],
                'is_required' => $definition['is_required'],
                'is_active' => true,
                'is_system' => true,
                'sort_order' => $definition['sort_order'],
            ]);
        }
    }

    private function fieldList(Event $event): array
    {
        return $event->formFields()
            ->get()
            ->map(fn (EventFormField $field) => $field->toFormArray())
            ->values()
            ->all();
    }

    private function fileSettings(array $settings): array
    {
        return [
            'accept' => in_array($settings['accept'] ?? null, ['image', 'document'], true) ? $settings['accept'] : 'image',
            'max_kb' => (int) ($settings['max_kb'] ?? 5120),
        ];
    }

    /**
     * A field of another event is answered with 404, so other events stay hidden.
     */
    private function ensureFieldBelongsToEvent(Event $event, EventFormField $field): void
    {
        abort_if((int) $field->event_id !== (int) $event->id, 404, 'Field not found.');
    }
}