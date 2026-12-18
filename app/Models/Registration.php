<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Registration extends Model
{
    protected $fillable = [
        'name',
        'mobile',
        'email',
        'gender',
        'city',
        'organization',
        'designation',
        'photo_path',
        'qr_token',
        'qr_sent_at',
    ];

    protected $casts = [
        'qr_sent_at' => 'datetime',
    ];

    // Include the photo URL whenever the model is converted to JSON
    protected $appends = ['photo_url'];

    protected static function booted(): void
    {
        // Generate a unique QR token automatically when a registration is created
        static::creating(function (Registration $registration) {
            if (empty($registration->qr_token)) {
                $registration->qr_token = self::generateUniqueToken();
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

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path
            ? Storage::disk('public')->url($this->photo_path)
            : null;
    }
}