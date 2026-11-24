<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\PasswordlessConfirmation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (PasswordlessConfirmation::isPasswordless($user)) {
            // Setting a first password: no current password exists, so a
            // fresh Google confirmation stands in for it.
            if (! PasswordlessConfirmation::recentlyConfirmed($request)) {
                throw ValidationException::withMessages([
                    'current_password' => 'Confirm with Google before setting a password.',
                ]);
            }

            $validated = $request->validate([
                'password' => ['required', Password::defaults(), 'confirmed'],
            ]);
        } else {
            $validated = $request->validate([
                'current_password' => ['required', 'current_password'],
                'password' => ['required', Password::defaults(), 'confirmed'],
            ]);
        }

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back();
    }
}
