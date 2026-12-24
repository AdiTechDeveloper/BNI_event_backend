<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventFormField extends Model
{
    // Types an admin can choose for a custom field
    public const CUSTOM_TYPES = [
        'text', 'textarea', 'number', 'email', 'mobile', 'date',
        'select', 'radio', 'checkbox', 'file',
    ];

    // Types that need a list of options
    public const CHOICE_TYPES = ['select', 'radio', 'checkbox'];

    // Built-in fields, saved in real database columns
    public const SYSTEM_KEYS = ['name', 'mobile', 'email', 'city', 'photo'];

    // Built-in fields that can never be switched off or made optional
    public const LOCKED_KEYS = ['name', 'mobile', 'email'];

    // Keys a custom field must not use
    public const RESERVED_KEYS = [
        'name', 'mobile', 'email', 'city', 'photo', 'payment_screenshot',
        'answers', 'event_id', 'id', 'qr_token', 'token',
    ];

    protected $fillable = [
        'event_id',
        'field_key',
        'label',
        'type',
        'placeholder',
        'help_text',
        'options',
        'settings',
        'is_required',
        'is_active',
        'is_system',
        'sort_order',
    ];

    protected $casts = [
        'options' => 'array',
        'settings' => 'array',
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'is_system' => 'boolean',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Shape used by the frontend to draw the form.
     */
    public function toFormArray(): array
    {
        return [
            'id' => $this->id,
            'field_key' => $this->field_key,
            'label' => $this->label,
            'type' => $this->type,
            'placeholder' => $this->placeholder,
            'help_text' => $this->help_text,
            'options' => $this->options ?? [],
            'settings' => $this->settings ?? (object) [],
            'is_required' => $this->is_required,
            'is_active' => $this->is_active,
            'is_system' => $this->is_system,
            'sort_order' => $this->sort_order,
        ];
    }
}