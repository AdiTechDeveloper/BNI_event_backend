<?php

namespace App\Support;

use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * "Are you a member?" step of the registration form.
 *
 * A member types their mobile number. If it is in the event's member list, their details
 * are filled in and some questions are hidden (for TRIDENT: "Reference by"), with a fixed
 * answer where needed (for example "BNI member").
 */
class MemberCheck
{
    public const DEFAULTS = [
        'enabled' => false,
        'question' => 'Are you a member?',
        'hide_fields' => [],
        'answers' => [],
    ];

    public static function settings(Event $event): array
    {
        $raw = $event->getAttributes()['member_check'] ?? null;
        $saved = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);

        return [
            'enabled' => (bool) ($saved['enabled'] ?? false),
            'question' => trim((string) ($saved['question'] ?? '')) ?: self::DEFAULTS['question'],
            'hide_fields' => array_values(array_filter((array) ($saved['hide_fields'] ?? []), 'is_string')),
            'answers' => array_filter((array) ($saved['answers'] ?? []), fn ($value) => is_string($value) && $value !== ''),
        ];
    }

    public static function save(Event $event, array $settings): void
    {
        $event->forceFill(['member_check' => json_encode($settings)])->save();
    }

    /**
     * What the public form needs. Member details are never part of it.
     */
    public static function publicSettings(Event $event): ?array
    {
        $settings = self::settings($event);

        if (! $settings['enabled'] || ! EventMember::where('event_id', $event->id)->exists()) {
            return null;
        }

        return $settings;
    }

    public static function findMember(Event $event, mixed $mobile): ?EventMember
    {
        $mobile = self::mobile($mobile);

        return $mobile ? EventMember::where('event_id', $event->id)->where('mobile', $mobile)->first() : null;
    }

    /**
     * Form values for a member: name, mobile, city, company and email where the form asks for them.
     */
    public static function prefill(Event $event, EventMember $member, Collection $fields): array
    {
        $values = [
            'name' => $member->name,
            'mobile' => $member->mobile,
        ];

        $keys = $fields->pluck('field_key')->all();

        if ($member->city && in_array('city', $keys, true)) {
            $values['city'] = self::cityValue($member->city, $fields->firstWhere('field_key', 'city'));
        }

        if ($member->email && in_array('email', $keys, true)) {
            $values['email'] = $member->email;
        }

        $companyField = $fields->first(fn (EventFormField $field) => ! $field->is_system
            && preg_match('/comp|comap|cmp|firm|busi|organi|enterprise|brand/i', $field->field_key . ' ' . $field->label));

        if ($member->company && $companyField) {
            $values[$companyField->field_key] = $member->company;
        }

        return $values;
    }

    /**
     * For a known member: hidden questions are no longer required and get their fixed answer.
     * Returns [rules, values to merge into the request].
     */
    public static function applyToRules(Event $event, array $rules): array
    {
        $settings = self::settings($event);
        $merge = [];

        foreach ($settings['hide_fields'] as $key) {
            if (in_array($key, ['name', 'mobile'], true) || ! isset($rules[$key])) {
                continue;
            }

            $current = is_string($rules[$key]) ? explode('|', $rules[$key]) : (array) $rules[$key];
            $current = array_map(fn ($rule) => $rule === 'required' ? 'nullable' : $rule, $current);

            if (! in_array('nullable', $current, true)) {
                array_unshift($current, 'nullable');
            }

            $rules[$key] = $current;
            $merge[$key] = $settings['answers'][$key] ?? null;
        }

        return [$rules, $merge];
    }

    public static function mobile(mixed $value): ?string
    {
        $digits = substr(preg_replace('/\D/', '', (string) $value), -10);

        return preg_match('/^[6-9]\d{9}$/', $digits) ? $digits : null;
    }

    /** "AJIT  SRIVASTAVA" becomes "Ajit Srivastava" */
    public static function niceName(?string $value): ?string
    {
        $value = trim(preg_replace('/\s+/', ' ', (string) $value));

        return $value === '' ? null : Str::title(Str::lower($value));
    }

    /**
     * Picks the city option that matches the member's city, so a dropdown shows it selected.
     */
    private static function cityValue(string $city, ?EventFormField $field): string
    {
        $city = self::niceName($city) ?? $city;

        foreach ((array) ($field?->options ?? []) as $option) {
            $value = is_array($option) ? (string) ($option['value'] ?? $option['label'] ?? '') : (string) $option;

            if (strcasecmp(trim($value), $city) === 0) {
                return $value;
            }
        }

        return $city;
    }
}
