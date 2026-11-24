<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Google-only accounts have no password to re-enter, so sensitive actions
 * (setting a password, deleting the account) instead need a fresh Google
 * sign-in for the same Google account. That sets Laravel's usual
 * auth.password_confirmed_at session timestamp.
 */
final class PasswordlessConfirmation
{
    public const INTENT_KEY = 'google_confirm_intent';

    public static function isPasswordless(User $user): bool
    {
        return $user->password === null;
    }

    public static function recentlyConfirmed(Request $request): bool
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);

        return $confirmedAt > 0 && (time() - $confirmedAt) < (int) config('auth.password_timeout', 10800);
    }

    public static function markConfirmed(Request $request): void
    {
        $request->session()->put('auth.password_confirmed_at', time());
    }
}
