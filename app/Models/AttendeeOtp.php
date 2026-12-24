<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A one-time login code sent by email or WhatsApp. Only a hash of the code is stored.
 */
class AttendeeOtp extends Model
{
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_WHATSAPP = 'whatsapp';

    protected $fillable = ['channel', 'destination', 'code_hash', 'attempts', 'expires_at', 'sent_at'];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'sent_at' => 'datetime',
    ];
}
