<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\Registration;
use App\Services\RegistrationFormService;
use App\Services\ConfirmationEmailSender;
use App\Services\WelcomeMessageSender;
use App\Support\MemberCheck;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EventRegistrationController extends Controller
{
    public function __construct(private RegistrationFormService $forms)
    {
    }

    /**
     * Public: the event details and the form structure the frontend should draw.
     */
    public function form(Event $event): JsonResponse
    {
        abort_unless($event->is_published, 404);

        $this->forms->ensureDefaults($event);

        $fields = $event->formFields()
            ->where('is_active', true)
            ->get()
            ->map(fn (EventFormField $field) => $field->toFormArray());

        return response()->json([
            'event' => $event->toPublicArray(),
            'fields' => $fields,
            // "Are you a member?" step, or null when the event has none
            'member_check' => MemberCheck::publicSettings($event),
        ]);
    }

    /**
     * Public: register for an event.
     * Send the request as form-data when the form has file fields.
     * For checkbox fields send the key with brackets, for example interests[].
     */
    public function store(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->is_published, 404);

        if (! $event->isRegistrationOpen()) {
            return response()->json([
                'message' => 'Registration is closed for this event.',
            ], 403);
        }

        $this->forms->ensureDefaults($event);
        $fields = $event->formFields()->where('is_active', true)->get();

        // Clean the mobile number, email and name before validation
        $request->merge($this->normalised($request));

        [$rules, $attributes] = $this->forms->rules($event, $fields);

        // Email can be made optional in the form builder
        $rules = $this->emailRules($rules, $fields);

        // Letters only for name, city and designation, a real company name, a proper email
        [$rules, $strictMessages] = $this->strictRules($rules, $fields);

        // Paid events with manual payment need a screenshot.
        // With Razorpay the attendee pays on the ticket page and the payment is confirmed automatically.
        $needsScreenshot = $event->is_paid && ! $event->usesRazorpay();

        // A known member (mobile number in the event's member list) skips the hidden questions,
        // which then get their fixed answer, for example "BNI member"
        if (MemberCheck::publicSettings($event) && MemberCheck::findMember($event, $request->input('mobile'))) {
            [$rules, $memberAnswers] = MemberCheck::applyToRules($event, $rules);
            $request->merge($memberAnswers);
        }

        if ($needsScreenshot) {
            $rules['payment_screenshot'] = ['required', 'image', 'mimes:jpg,jpeg,png', 'max:4096'];
            $attributes['payment_screenshot'] = 'payment screenshot';
        }

        $validated = $request->validate($rules, array_merge($this->messages(), $strictMessages), $attributes);

        // Paths of files saved during this request, removed again if something fails
        $storedFiles = [];
        $row = ['event_id' => $event->id];
        $answers = [];

        foreach ($fields as $field) {
            $key = $field->field_key;

            if ($field->type === 'file') {
                if ($request->hasFile($key)) {
                    $folder = $key === 'photo' ? 'registrations/photos' : 'registrations/files';
                    $path = $request->file($key)->store($folder, 'public');
                    $storedFiles[] = $path;

                    if ($key === 'photo') {
                        $row['photo_path'] = $path;
                    } else {
                        $answers[$key] = $path;
                    }
                }
                continue;
            }

            $value = $validated[$key] ?? null;

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if ($field->is_system) {
                // name, mobile, email and city are real columns
                $row[$key] = $value;
            } else {
                $answers[$key] = $field->type === 'number' ? $value + 0 : $value;
            }
        }

        $row['answers'] = $answers ?: null;

        // Payment details
        if ($event->is_paid) {
            $row['payment_status'] = Registration::PAYMENT_PENDING;
            $row['payment_amount'] = $event->fee_amount;

            if ($needsScreenshot) {
                $path = $request->file('payment_screenshot')->store('registrations/payments', 'public');
                $storedFiles[] = $path;
                $row['payment_screenshot_path'] = $path;
            }
        } else {
            $row['payment_status'] = Registration::PAYMENT_NOT_REQUIRED;
        }

        try {
            $registration = Registration::create($row);
        } catch (QueryException $e) {
            Storage::disk('public')->delete($storedFiles);

            // 23000 = unique constraint violation. This happens if two identical
            // requests arrive at the same moment and both pass the validation check.
            if ($e->getCode() === '23000') {
                throw ValidationException::withMessages([
                    'mobile' => ['This mobile number or email is already registered for this event.'],
                ]);
            }

            throw $e;
        }

        // WhatsApp thank-you message. It is sent after the response,
        // so the attendee does not wait for the WhatsApp panel.
        // WhatsApp thank-you and confirmation email go out after the answer is sent,
        // so the person does not wait for them. Neither can undo the registration.
        $registrationId = $registration->id;
        $sendWhatsApp = (bool) $event->whatsapp_welcome_enabled;

        app()->terminating(function () use ($registrationId, $sendWhatsApp) {
            $saved = Registration::with('event')->find($registrationId);

            if (! $saved) {
                return;
            }

            if ($sendWhatsApp) {
                app(WelcomeMessageSender::class)->send($saved);
            }

            app(ConfirmationEmailSender::class)->send($saved);
        });

        $registration->load('event:id,name,slug');

        return response()->json([
            'message' => 'Registration successful.',
            'data' => $registration->toAttendeeArray(),
            'qr_code' => $registration->qrDataUri(),
            'qr_image_url' => url('/api/registration/' . $registration->qr_token . '/qr'),
            // razorpay = the ticket page shows the payment QR next
            'payment_mode' => $event->usesRazorpay() ? 'razorpay' : 'manual',
        ], 201);
    }

    /**
     * Remove spaces and the +91, 91 or 0 prefix from the mobile number,
     * and lower-case the email. An empty email becomes null.
     */
    private function normalised(Request $request): array
    {
        $mobile = preg_replace('/[\s\-]/', '', (string) $request->input('mobile'));
        $mobile = preg_replace('/^(\+91|91|0)(?=\d{10}$)/', '', $mobile);
        $email = strtolower(trim((string) $request->input('email')));

        return [
            'mobile' => $mobile,
            'email' => $email !== '' ? $email : null,
            'name' => trim((string) $request->input('name')),
        ];
    }

    /**
     * Extra checks for the common fields. The field is recognised from its key and label,
     * so custom fields from the form builder ("Company name", "Reference by") are covered too.
     * The same checks run in the React form (src/lib/fieldRules.js).
     *
     * @return array{0: array, 1: array} [rules, messages]
     */
    private function strictRules(array $rules, $fields): array
    {
        $noRepeats = 'not_regex:/(.)\1{3,}/u';

        $kinds = [
            'person' => [
                'rules' => ['regex:/^[\pL\pM][\pL\pM .\'-]*$/u', 'min:2', 'max:80', $noRepeats],
                'message' => 'Please use letters only, for example Rahul Shah.',
            ],
            'city' => [
                'rules' => ['regex:/^[\pL\pM][\pL\pM .-]*$/u', 'min:2', 'max:50', $noRepeats],
                'message' => 'Please enter a city name using letters only.',
            ],
            'designation' => [
                'rules' => ['regex:/^[\pL\pM][\pL\pM .,&\/()-]*$/u', 'min:2', 'max:60', $noRepeats],
                'message' => 'Please use letters only, for example Managing Director.',
            ],
            'company' => [
                'rules' => ['regex:/^(?=(?:.*\pL){2})[\pL\pM\pN .,&\'()\/-]+$/u', 'min:2', 'max:100', $noRepeats],
                'message' => 'Please enter a real company name.',
            ],
            'email' => [
                'rules' => ['regex:/^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/'],
                'message' => 'Please enter a valid email address, for example name@gmail.com.',
            ],
        ];

        $messages = [];

        foreach ($fields as $field) {
            $key = $field->field_key;

            // A dropdown with "Other": the person types their own answer, for example a city
            // that is not in the list. Every answer is then checked like typed text.
            if ($field->type === 'select' && $this->hasOtherOption($field->options ?? [])) {
                if (! isset($rules[$key])) {
                    continue;
                }

                $current = $this->withoutInRule(is_string($rules[$key]) ? explode('|', $rules[$key]) : (array) $rules[$key]);
                $kind = $this->fieldKind($field);
                $extra = $kind ? $kinds[$kind]['rules'] : ['min:2', 'max:100', $noRepeats];

                $rules[$key] = array_merge($current, $extra, ['not_in:Other,other,OTHER']);
                $messages["{$key}.not_in"] = 'Please type your ' . strtolower($field->label) . '.';
                $messages["{$key}.regex"] = $kind ? $kinds[$kind]['message'] : 'Please check what you typed.';
                $messages["{$key}.not_regex"] = 'This does not look right. Please check what you typed.';

                continue;
            }

            // A dropdown answer must be one of the admin's options. It is not checked like typed text.
            if (in_array($field->type, ['select', 'radio'], true)) {
                if (isset($rules[$key]) && ! empty($field->options)) {
                    $current = is_string($rules[$key]) ? explode('|', $rules[$key]) : (array) $rules[$key];
                    $rules[$key] = array_merge($current, [Rule::in($this->optionValues($field->options))]);
                    $messages["{$key}.in"] = 'Please choose an option from the list.';
                }

                continue;
            }

            if ($field->type === 'checkbox') {
                continue;
            }

            $kind = $field->type === 'email' ? 'email' : $this->fieldKind($field);

            if (! $kind || ! isset($rules[$key])) {
                continue;
            }

            $current = is_string($rules[$key]) ? explode('|', $rules[$key]) : (array) $rules[$key];
            $rules[$key] = array_merge($current, $kinds[$kind]['rules']);

            $messages["{$key}.regex"] = $kinds[$kind]['message'];
            $messages["{$key}.not_regex"] = 'This does not look right. Please check what you typed.';
        }

        return [$rules, $messages];
    }

    private function hasOtherOption(array $options): bool
    {
        return in_array('other', array_map(fn ($value) => strtolower(trim($value)), $this->optionValues($options)), true);
    }

    /**
     * Removes the "must be one of the options" rule, which the form service may have added.
     */
    private function withoutInRule(array $rules): array
    {
        return array_values(array_filter($rules, function ($rule) {
            if ($rule instanceof \Illuminate\Validation\Rules\In) {
                return false;
            }

            return ! (is_string($rule) && str_starts_with($rule, 'in:'));
        }));
    }

    /**
     * Option values as saved by the form builder: plain strings, or { value, label } pairs.
     */
    private function optionValues(array $options): array
    {
        return array_values(array_map(
            fn ($option) => is_array($option) ? (string) ($option['value'] ?? $option['label'] ?? '') : (string) $option,
            $options
        ));
    }

    private function fieldKind($field): ?string
    {
        $text = strtolower($field->field_key . ' ' . $field->label);

        return match (true) {
            $field->field_key === 'name' => 'person',
            (bool) preg_match('/company|comapny|organisation|organization|firm|business/', $text) => 'company',
            (bool) preg_match('/designation|position|job title|role/', $text) => 'designation',
            (bool) preg_match('/refer|refrence|reference/', $text) => 'person',
            $field->field_key === 'city' || (bool) preg_match('/\bcity\b/', $text) => 'city',
            default => null,
        };
    }

    /**
     * When the email field is not required, an empty email is allowed.
     * A filled email is still checked for format and duplicates.
     */
    private function emailRules(array $rules, $fields): array
    {
        $emailField = $fields->firstWhere('field_key', 'email');

        if (! $emailField || $emailField->is_required || ! isset($rules['email'])) {
            return $rules;
        }

        $emailRules = is_string($rules['email']) ? explode('|', $rules['email']) : (array) $rules['email'];
        $emailRules = array_values(array_filter($emailRules, fn ($rule) => $rule !== 'required'));

        if (! in_array('nullable', $emailRules, true)) {
            array_unshift($emailRules, 'nullable');
        }

        $rules['email'] = $emailRules;

        return $rules;
    }

    private function messages(): array
    {
        return [
            'name.regex' => 'The name may only contain letters, spaces, dots, apostrophes and hyphens.',
            'mobile.regex' => 'Enter a valid 10 digit Indian mobile number.',
            'mobile.unique' => 'This mobile number is already registered for this event.',
            'email.unique' => 'This email address is already registered for this event.',
        ];
    }
}