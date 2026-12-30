<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Named request limits.
 *
 * Why named limits: a plain "throttle:10,1" counts every public request from one IP together,
 * so opening the event page (event, form, logo...) used up the 10 tries meant for "Register"
 * and people saw "Too many attempts" on their first try.
 * Each limit below has its own counter.
 *
 * Many visitors share one IP (venue Wi-Fi, Jio and Airtel mobile data), so the IP limits are
 * generous and the strict limits are per mobile number or login instead.
 */
class RateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Reading public pages: event, form, pass, QR image
        RateLimiter::for('public-read', fn (Request $request) => Limit::perMinute(300)->by('read|' . $request->ip()));

        // Registration submit
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(120)->by('register-ip|' . $request->ip()),
            Limit::perMinute(5)->by('register-mobile|' . self::digits($request->input('mobile'))),
        ]);

        // "Are you a member?" mobile number check
        RateLimiter::for('member-lookup', fn (Request $request) => [
            Limit::perMinute(60)->by('member-ip|' . $request->ip()),
            Limit::perMinute(5)->by('member-mobile|' . self::digits($request->input('mobile'))),
        ]);

        // Sending a login code. The controller also waits 60 seconds between two codes.
        RateLimiter::for('otp-send', fn (Request $request) => [
            Limit::perMinute(60)->by('otp-ip|' . $request->ip()),
            Limit::perMinute(3)->by('otp-login|' . self::login($request->input('login'))),
        ]);

        // Checking a login code. The controller also allows only 5 wrong codes per code.
        RateLimiter::for('otp-verify', fn (Request $request) => [
            Limit::perMinute(120)->by('verify-ip|' . $request->ip()),
            Limit::perMinute(10)->by('verify-login|' . self::login($request->input('login'))),
        ]);

        // Staff and admin sign in
        RateLimiter::for('staff-login', fn (Request $request) => [
            Limit::perMinute(60)->by('staff-ip|' . $request->ip()),
            Limit::perMinute(10)->by('staff-user|' . self::login($request->input('username', $request->input('email')))),
        ]);

        // Payment screenshot and Razorpay calls from the pass page
        RateLimiter::for('payment', fn (Request $request) => Limit::perMinute(60)->by('payment|' . $request->ip()));

        RateLimiter::for('webhook', fn (Request $request) => Limit::perMinute(300)->by('webhook|' . $request->ip()));

        // Logged in users: per account, so staff on the same Wi-Fi do not block each other
        RateLimiter::for('scan', fn (Request $request) => Limit::perMinute(120)->by('scan|' . self::account($request)));
        RateLimiter::for('certificate', fn (Request $request) => Limit::perMinute(20)->by('certificate|' . self::account($request)));
    }

    private static function digits(mixed $value): string
    {
        return substr(preg_replace('/\D/', '', (string) $value), -10) ?: 'none';
    }

    private static function login(mixed $value): string
    {
        return strtolower(trim((string) $value)) ?: 'none';
    }

    private static function account(Request $request): string
    {
        $user = $request->user();

        return $user ? class_basename($user) . ':' . $user->getAuthIdentifier() : $request->ip();
    }
}