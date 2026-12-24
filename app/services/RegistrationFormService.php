<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventFormField;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class RegistrationFormService
{
    /**
     * Create the built-in fields for an event the first time its form is used.
     */
    public function ensureDefaults(Event $event): void
    {
        if ($event->formFields()->exists()) {
            return;
        }

        $defaults = [
            [
                'field_key' => 'name',
                'label' => 'Full Name',
                'type' => 'text',
                'placeholder' => 'Enter your full name',
                'is_required' => true,
            ],
            [
                'field_key' => 'mobile',
                'label' => 'Mobile Number',
                'type' => 'mobile',
                'placeholder' => '10 digit mobile number',
                'is_required' => true,
            ],
            [
                'field_key' => 'email',
                'label' => 'Email Address',
                'type' => 'email',
                'placeholder' => 'Enter your email address',
                'is_required' => true,
            ],
            [
                'field_key' => 'city',
                'label' => 'City',
                'type' => 'text',
                'placeholder' => 'Enter your city',
                'is_required' => false,
            ],
            [
                'field_key' => 'photo',
                'label' => 'Photo',
                'type' => 'file',
                'help_text' => 'JPG or PNG, up to 2 MB.',
                'settings' => ['accept' => 'image', 'max_kb' => 2048],
                'is_required' => false,
            ],
        ];

        foreach ($defaults as $index => $field) {
            $event->formFields()->create($field + [
                'is_active' => true,
                'is_system' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
        }
    }

    /**
     * Build the validation rules and the readable field names for the active fields.
     *
     * @return array{0: array, 1: array}
     */
    public function rules(Event $event, Collection $fields): array
    {
        $rules = [];
        $attributes = [];

        foreach ($fields as $field) {
            $key = $field->field_key;
            $attributes[$key] = $field->label;
            $presence = $field->is_required ? 'required' : 'nullable';
            $settings = $field->settings ?? [];

            // Built-in fields are saved in real columns and have fixed rules
            if ($field->is_system) {
                $rules[$key] = $this->systemRules($event, $key, $presence);
                continue;
            }

            switch ($field->type) {
                case 'text':
                    $rules[$key] = $this->lengthRules($presence, $settings, 255);
                    break;

                case 'textarea':
                    $rules[$key] = $this->lengthRules($presence, $settings, 2000);
                    break;

                case 'number':
                    $numberRules = [$presence, 'numeric'];
                    if (isset($settings['min'])) {
                        $numberRules[] = 'min:' . $settings['min'];
                    }
                    if (isset($settings['max'])) {
                        $numberRules[] = 'max:' . $settings['max'];
                    }
                    $rules[$key] = $numberRules;
                    break;

                case 'email':
                    $rules[$key] = [$presence, 'email:rfc', 'max:150'];
                    break;

                case 'mobile':
                    $rules[$key] = [$presence, 'regex:/^[6-9]\d{9}$/'];
                    break;

                case 'date':
                    $rules[$key] = [$presence, 'date'];
                    break;

                case 'select':
                case 'radio':
                    $rules[$key] = [$presence, Rule::in($field->options ?? [])];
                    break;

                case 'checkbox':
                    $rules[$key] = $field->is_required
                        ? ['required', 'array', 'min:1']
                        : ['nullable', 'array'];
                    $rules[$key . '.*'] = ['string', Rule::in($field->options ?? [])];
                    break;

                case 'file':
                    $rules[$key] = $this->fileRules($presence, $settings);
                    break;
            }
        }

        return [$rules, $attributes];
    }

    private function systemRules(Event $event, string $key, string $presence): array
    {
        return match ($key) {
            'name' => ['required', 'string', 'min:2', 'max:100', "regex:/^[\p{L}\s.'-]+$/u"],
            'mobile' => [
                'required',
                'regex:/^[6-9]\d{9}$/',
                Rule::unique('registrations', 'mobile')->where('event_id', $event->id),
            ],
            'email' => [
                'required',
                'email:rfc',
                'max:150',
                Rule::unique('registrations', 'email')->where('event_id', $event->id),
            ],
            'city' => [$presence, 'string', 'max:100'],
            'photo' => [$presence, 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            default => [$presence, 'string', 'max:255'],
        };
    }

    private function lengthRules(string $presence, array $settings, int $defaultMax): array
    {
        $rules = [$presence, 'string', 'max:' . (int) ($settings['max'] ?? $defaultMax)];

        if (isset($settings['min'])) {
            $rules[] = 'min:' . (int) $settings['min'];
        }

        return $rules;
    }

    private function fileRules(string $presence, array $settings): array
    {
        $maxKb = min((int) ($settings['max_kb'] ?? 2048), 5120);

        if (($settings['accept'] ?? 'image') === 'document') {
            return [$presence, 'file', 'mimes:pdf,jpg,jpeg,png', 'max:' . $maxKb];
        }

        return [$presence, 'image', 'mimes:jpg,jpeg,png', 'max:' . $maxKb];
    }
}