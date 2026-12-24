<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Someone who registered for an event and logs in to see their pass.
 * The account is found by email (email code) or by mobile number (WhatsApp code).
 */
class Attendee extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['name', 'email', 'mobile'];

    protected $hidden = ['remember_token'];

    /**
     * Registrations made with this attendee's email or mobile number.
     */
    public function registrationsQuery(): Builder
    {
        return Registration::query()->where(function (Builder $query) {
            $hasCondition = false;

            if ($this->email) {
                $query->where('email', $this->email);
                $hasCondition = true;
            }

            if ($this->mobile) {
                $hasCondition
                    ? $query->orWhere('mobile', $this->mobile)
                    : $query->where('mobile', $this->mobile);
                $hasCondition = true;
            }

            // An account without email and mobile never matches anything
            if (! $hasCondition) {
                $query->whereRaw('1 = 0');
            }
        });
    }

    public function owns(Registration $registration): bool
    {
        if ($this->email && strtolower(trim((string) $registration->email)) === strtolower($this->email)) {
            return true;
        }

        return $this->mobile && (string) $registration->mobile === (string) $this->mobile;
    }

    public function toPortalArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'mobile' => $this->mobile,
        ];
    }
}
