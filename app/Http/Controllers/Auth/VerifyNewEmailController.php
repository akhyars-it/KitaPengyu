<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyNewEmailController extends Controller
{
    /**
     * Swap the user's email for the pending one once they prove they own it.
     */
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless((string) $user->getKey() === $id, 403);
        abort_unless(
            $user->pending_email !== null && hash_equals(sha1($user->pending_email), $hash),
            403,
        );

        if (User::query()->where('email', $user->pending_email)->whereKeyNot($user->getKey())->exists()) {
            $user->forceFill(['pending_email' => null])->save();

            return redirect()->route('profile.edit')
                ->withErrors(['email' => 'That email address is already used by another account.']);
        }

        $user->forceFill([
            'email' => $user->pending_email,
            'pending_email' => null,
            'email_verified_at' => now(),
        ])->save();

        return redirect()->route('profile.edit')->with('status', 'email-changed');
    }
}
