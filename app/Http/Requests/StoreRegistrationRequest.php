<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Public form, anyone can register
        return true;
    }

    /**
     * Clean the input before validation runs.
     * Removes spaces, dashes and the +91 / 91 / 0 prefix from the mobile number.
     */
    protected function prepareForValidation(): void
    {
        $mobile = preg_replace('/[\s\-]/', '', (string) $this->input('mobile'));
        $mobile = preg_replace('/^(\+91|91|0)(?=\d{10}$)/', '', $mobile);

        $this->merge([
            'mobile' => $mobile,
            'email' => strtolower(trim((string) $this->input('email'))),
            'name' => trim((string) $this->input('name')),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100', "regex:/^[\p{L}\s.'-]+$/u"],
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/', 'unique:registrations,mobile'],
            'email' => ['required', 'email:rfc', 'max:150', 'unique:registrations,email'],
            'gender' => ['nullable', 'in:male,female,other'],
            'city' => ['nullable', 'string', 'max:100'],
            'organization' => ['nullable', 'string', 'max:150'],
            'designation' => ['nullable', 'string', 'max:100'],
            // Change "nullable" to "required" if the photo must be mandatory
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'The name may only contain letters, spaces, dots, apostrophes and hyphens.',
            'mobile.regex' => 'Enter a valid 10 digit Indian mobile number.',
            'mobile.unique' => 'This mobile number is already registered.',
            'email.unique' => 'This email address is already registered.',
            'photo.image' => 'The uploaded file must be an image.',
            'photo.mimes' => 'The photo must be a JPG or PNG file.',
            'photo.max' => 'The photo must not be larger than 2 MB.',
        ];
    }
}