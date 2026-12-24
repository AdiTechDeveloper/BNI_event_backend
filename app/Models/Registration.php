<?php

namespace App\Models;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Registration extends Model
{
    public const PAYMENT_NOT_REQUIRED = 'not_required';
    public const PAYMENT_PENDING = 'pending';
    public const PAYMENT_VERIFIED = 'verified';
    public const PAYMENT_REJECTED = 'rejected';

    protected $fillable = [
        'event_id',
        'serial',
        'registration_no',
        'name',
        'mobile',
        'email',
        'city',
        'photo_path',
        'answers',
        'qr_token',
        'qr_sent_at',
        'payment_status',
        'payment_amount',
        'payment_screenshot_path',
        'payment_verified_by',
        'payment_verified_at',
        'payment_remark',
        'razorpay_qr_id',
        'razorpay_qr_image_url',
        'razorpay_qr_expires_at',
        'razorpay_payment_id',
    ];

    protected $casts = [
        'serial' => 'integer',
        'answers' => 'array',
        'qr_sent_at' => 'datetime',
        'payment_amount' => 'decimal:2',
        'payment_verified_at' => 'datetime',
        'razorpay_qr_expires_at' => 'datetime',
    ];

    // Include file URLs whenever the model is converted to JSON
    protected $appends = ['photo_url', 'payment_screenshot_url'];

    // Never expose the raw storage paths in API responses
    protected $hidden = ['photo_path', 'payment_screenshot_path'];

    protected static function booted(): void
    {
        static::creating(function (Registration $registration) {
            // Random token stored inside the QR code
            if (empty($registration->qr_token)) {
                $registration->qr_token = self::generateUniqueToken();
            }

            // Event-wise registration ID, for example ABM-0007
            if (empty($registration->registration_no) && $registration->event_id) {
                $event = $registration->relationLoaded('event')
                    ? $registration->event
                    : Event::find($registration->event_id);

                if ($event) {
                    $serial = $event->nextRegistrationSerial();
                    $registration->serial = $serial;
                    $registration->registration_no = sprintf('%s-%04d', $event->registrationPrefix(), $serial);
                }
            }
        });
    }

    public static function generateUniqueToken(): string
    {
        do {
            $token = Str::random(32);
        } while (self::where('qr_token', $token)->exists());

        return $token;
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(CheckpointScan::class);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path
            ? Storage::disk('public')->url($this->photo_path)
            : null;
    }

    public function getPaymentScreenshotUrlAttribute(): ?string
    {
        return $this->payment_screenshot_path
            ? Storage::disk('public')->url($this->payment_screenshot_path)
            : null;
    }

    /**
     * Generate the QR code as raw PNG binary.
     * The QR contains only the random token, never personal data.
     */
    public function qrPngBinary(int $size = 300): string
    {
        $result = Builder::create()
            ->writer(new PngWriter())
            ->data($this->qr_token)
            ->size($size)
            ->margin(10)
            ->build();

        return $result->getString();
    }

    /**
     * QR code as a base64 data URI, ready to use in an <img src="...">.
     */
    public function qrDataUri(int $size = 300): string
    {
        return 'data:image/png;base64,' . base64_encode($this->qrPngBinary($size));
    }

    /**
     * What the attendee themself is allowed to see about their registration.
     */
    public function toAttendeeArray(): array
    {
        $event = $this->relationLoaded('event') ? $this->event : null;

        return [
            'id' => $this->id,
            'registration_no' => $this->registration_no,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'city' => $this->city,
            'photo_url' => $this->photo_url,
            'answers' => $this->answers ?? (object) [],
            'qr_token' => $this->qr_token,
            'payment_status' => $this->payment_status,
            'payment_remark' => $this->payment_remark,
            'payment_screenshot_url' => $this->payment_screenshot_url,
            'paid_online' => filled($this->razorpay_payment_id),
            'event' => $event ? [
                'id' => $event->id,
                'name' => $event->name,
                'slug' => $event->slug,
            ] : null,
        ];
    }
}
