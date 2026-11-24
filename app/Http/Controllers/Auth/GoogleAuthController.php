<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PasswordlessConfirmation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(): SymfonyRedirect
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Re-authenticate a signed-in, Google-only user before a sensitive
     * action. Uses the same callback URL as sign-in.
     */
    public function confirm(Request $request): SymfonyRedirect
    {
        abort_if($request->user()->google_id === null, 404);

        $request->session()->put(PasswordlessConfirmation::INTENT_KEY, true);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->user() !== null) {
            return $this->confirmCallback($request);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            // Cancelled consent, an expired/invalid state, or a provider error.
            Log::info('Google sign-in failed', ['exception' => $exception::class]);

            return $this->failed('Google sign-in was cancelled or expired. Please try again.');
        }

        $email = Str::lower((string) $googleUser->getEmail());

        if ($email === '' || ! $this->googleVerifiedEmail($googleUser)) {
            return $this->failed('Your Google account email is not verified, so it cannot be used to sign in.');
        }

        $user = DB::transaction(fn () => $this->resolveUser($googleUser, $email));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function confirmCallback(Request $request): RedirectResponse
    {
        if (! $request->session()->pull(PasswordlessConfirmation::INTENT_KEY, false)) {
            return redirect()->route('dashboard');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->confirmFailed('Google confirmation was cancelled or expired. Please try again.');
        }

        if ($googleUser->getId() !== $request->user()->google_id || ! $this->googleVerifiedEmail($googleUser)) {
            return $this->confirmFailed('Please confirm with the Google account linked to Rumah.');
        }

        PasswordlessConfirmation::markConfirmed($request);

        return redirect()->intended(route('profile.edit', absolute: false))
            ->with('status', 'google-confirmed');
    }

    private function confirmFailed(string $message): RedirectResponse
    {
        return redirect()->route('profile.edit')->withErrors(['google_confirmation' => $message]);
    }

    private function resolveUser(SocialiteUser $googleUser, string $email): User
    {
        $user = User::query()->where('google_id', $googleUser->getId())->lockForUpdate()->first();

        if ($user !== null) {
            return $user;
        }

        $user = User::query()->where('email', $email)->lockForUpdate()->first();

        if ($user === null) {
            $user = new User([
                'name' => $googleUser->getName() ?: 'Google User',
                'email' => $email,
                'google_id' => $googleUser->getId(),
                'avatar' => $googleUser->getAvatar(),
                'password' => null,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            return $user;
        }

        if ($user->email_verified_at === null) {
            // Nobody has proven they own this address yet, so whoever set the
            // existing password may not be the real owner. Google has now
            // proven ownership: drop the unproven credentials and sessions.
            $this->revokeUnverifiedCredentials($user);
        }

        $user->forceFill([
            'google_id' => $googleUser->getId(),
            'avatar' => $googleUser->getAvatar() ?? $user->avatar,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        return $user;
    }

    private function revokeUnverifiedCredentials(User $user): void
    {
        $user->forceFill([
            'password' => null,
            'pending_email' => null,
            'remember_token' => Str::random(60),
        ]);

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }

        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
    }

    private function googleVerifiedEmail(SocialiteUser $googleUser): bool
    {
        $raw = $googleUser instanceof AbstractUser ? $googleUser->getRaw() : [];
        $verified = $raw['email_verified'] ?? $raw['verified_email'] ?? false;

        return $verified === true || $verified === 'true' || $verified === 1 || $verified === '1';
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
