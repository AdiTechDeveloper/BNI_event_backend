<?php

namespace App\Models;

use App\Support\EventTheme;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Event extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'registration_prefix',
        'short_description',
        'description',
        'start_at',
        'end_at',
        'venue_name',
        'venue_address',
        'map_url',
        'banner_path',
        'brochure_path',
        'logo_path',
        'is_published',
        'registration_open',
        'registration_deadline',
        'is_paid',
        'fee_amount',
        'payment_upi_id',
        'payment_qr_path',
        'payment_mode',
        'razorpay_key_id',
        'razorpay_key_secret',
        'razorpay_webhook_secret',
        'payment_instructions',
        'certificate_released',
        'certificate_template_path',
        'certificate_settings',
        'theme',
        'partner_logo_path',
        'whatsapp_welcome_enabled',
        'whatsapp_welcome_message',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'registration_deadline' => 'datetime',
        'is_published' => 'boolean',
        'registration_open' => 'boolean',
        'is_paid' => 'boolean',
        'certificate_released' => 'boolean',
        'certificate_settings' => 'array',
        'theme' => 'array',
        'whatsapp_welcome_enabled' => 'boolean',
        'fee_amount' => 'decimal:2',
        'registration_counter' => 'integer',
        // Stored encrypted with APP_KEY, never sent in any response
        'razorpay_key_secret' => 'encrypted',
        'razorpay_webhook_secret' => 'encrypted',
    ];

    // Send file URLs instead of raw storage paths
    protected $appends = ['banner_url', 'brochure_url', 'logo_url', 'partner_logo_url', 'payment_qr_url'];

    protected $hidden = [
        'banner_path',
        'brochure_path',
        'logo_path',
        'partner_logo_path',
        'payment_qr_path',
        'certificate_template_path',
        'registration_counter',
        'razorpay_key_secret',
        'razorpay_webhook_secret',
    ];

    /**
     * Admins and staff who belong to this event.
     */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Fields of the registration form, in display order.
     */
    public function formFields(): HasMany
    {
        return $this->hasMany(EventFormField::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Everyone who registered for this event.
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Checkpoints of this event, in display order.
     */
    public function checkpoints(): HasMany
    {
        return $this->hasMany(Checkpoint::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Super admins see every event, admins see only their assigned events.
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->hasRole('super_admin')) {
            return $query;
        }

        return $query->whereHas('admins', fn (Builder $q) => $q->where('users.id', $user->id));
    }

    public function isAccessibleBy(User $user): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $this->admins()->where('users.id', $user->id)->exists();
    }

    /**
     * True when the public registration form should accept new registrations.
     */
    public function isRegistrationOpen(): bool
    {
        if (! $this->is_published || ! $this->registration_open) {
            return false;
        }

        return $this->registration_deadline === null || $this->registration_deadline->isFuture();
    }

    /**
     * True when attendees of this paid event pay with an automatic Razorpay QR code.
     */
    public function usesRazorpay(): bool
    {
        return $this->is_paid
            && $this->payment_mode === 'razorpay'
            && filled($this->razorpay_key_id)
            && filled($this->razorpay_key_secret);
    }

    /**
     * Code at the start of every registration ID of this event, for example "ABM".
     * It is saved the first time it is needed, so renaming the event later
     * does not change the IDs people already have.
     */
    public function registrationPrefix(): string
    {
        if (! $this->registration_prefix) {
            $this->registration_prefix = static::makeRegistrationPrefix($this->name);
            $this->saveQuietly();
        }

        return $this->registration_prefix;
    }

    /**
     * Gives the next running number of this event.
     * LAST_INSERT_ID(expr) makes the increase and the read one safe step in MySQL,
     * so two people registering at the same second always get different numbers.
     */
    public function nextRegistrationSerial(): int
    {
        DB::update(
            'UPDATE events SET registration_counter = LAST_INSERT_ID(registration_counter + 1) WHERE id = ?',
            [$this->id]
        );

        return (int) DB::selectOne('SELECT LAST_INSERT_ID() AS serial')->serial;
    }

    /**
     * "Ahmedabad Business Meet" -> "ABM", "Expo" -> "EXP"
     */
    public static function makeRegistrationPrefix(string $name): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^A-Za-z0-9 ]/', ' ', $name))) ?: [];
        $initials = '';

        foreach ($words as $word) {
            if ($word !== '') {
                $initials .= strtoupper($word[0]);
            }
        }

        if (strlen($initials) >= 2) {
            return substr($initials, 0, 4);
        }

        $letters = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));

        return $letters !== '' ? substr($letters, 0, 3) : 'EVT';
    }

    /**
     * Build a unique slug from a name, for example "tech-summit-2027" or "tech-summit-2027-2".
     */
    public static function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'event';
        $slug = $base;
        $counter = 2;

        while (static::where('slug', $slug)
            ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base . '-' . $counter++;
        }

        return $slug;
    }

    public function getBannerUrlAttribute(): ?string
    {
        return $this->banner_path ? Storage::disk('public')->url($this->banner_path) : null;
    }

    public function getBrochureUrlAttribute(): ?string
    {
        return $this->brochure_path ? Storage::disk('public')->url($this->brochure_path) : null;
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /**
     * Second logo shown next to the event logo in the header, for example the organiser.
     */
    public function getPartnerLogoUrlAttribute(): ?string
    {
        return $this->partner_logo_path ? Storage::disk('public')->url($this->partner_logo_path) : null;
    }

    /**
     * Colours and fonts of the public pages, with every missing value filled in.
     */
    public function resolvedTheme(): array
    {
        return EventTheme::resolve($this->theme);
    }

    public function getPaymentQrUrlAttribute(): ?string
    {
        return $this->payment_qr_path ? Storage::disk('public')->url($this->payment_qr_path) : null;
    }

    /**
     * Not appended to every response, only sent by the certificate API.
     */
    public function getCertificateTemplateUrlAttribute(): ?string
    {
        return $this->certificate_template_path
            ? Storage::disk('public')->url($this->certificate_template_path)
            : null;
    }

    /**
     * Fields that are safe to show on the public event page and registration form.
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'start_at' => $this->start_at,
            'end_at' => $this->end_at,
            'venue_name' => $this->venue_name,
            'venue_address' => $this->venue_address,
            'map_url' => $this->map_url,
            'banner_url' => $this->banner_url,
            'brochure_url' => $this->brochure_url,
            'logo_url' => $this->logo_url,
            'partner_logo_url' => $this->partner_logo_url,
            'theme' => $this->resolvedTheme(),
            'registration_open' => $this->isRegistrationOpen(),
            'registration_deadline' => $this->registration_deadline,
            'is_paid' => $this->is_paid,
            'fee_amount' => $this->fee_amount,
            'payment_upi_id' => $this->payment_upi_id,
            'payment_qr_url' => $this->payment_qr_url,
            'payment_mode' => $this->usesRazorpay() ? 'razorpay' : 'manual',
            'payment_instructions' => $this->payment_instructions,
        ];
    }
}
