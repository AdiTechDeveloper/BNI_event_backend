<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendeeLoginCode extends Model
{
    protected $fillable = [
        'email',
        'code_hash',
        'attempts',
        'expires_at',
        'used_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    protected $hidden = ['code_hash'];

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}