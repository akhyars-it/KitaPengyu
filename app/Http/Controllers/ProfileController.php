<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Notifications\VerifyNewEmailNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $membership = $user->activeMembership;
        $membership?->loadMissing('house');

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'pendingEmail' => $user->pending_email,
            'profilePictureUrl' => $user->profile_picture
                ? asset('storage/'.$user->profile_picture)
                : null,
            'tenant' => $membership && ! $membership->house->isArchived()
                ? [
                    'name' => $user->name,
                    'house_address' => $membership->house->address,
                    'room_type' => $membership->room_type,
                    'residence_start_date' => $membership->residence_start_date?->toDateString(),
                    'contract_end_date' => $membership->contract_end_date?->toDateString(),
                    'parking_lot_number' => $membership->parking_lot_number,
                ]
                : null,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->safe()->only(['name']));

        $newEmail = $request->validated('email');
        $emailChangeRequested = false;

        if ($newEmail === $user->email) {
            // Re-submitting the current address cancels any pending change.
            $user->pending_email = null;
        } elseif ($newEmail !== $user->pending_email || $request->boolean('resend_email_change')) {
            // The new address only takes effect once its owner confirms it.
            $user->pending_email = $newEmail;
            $emailChangeRequested = true;
        }

        if ($request->hasFile('profile_picture')) {
            if ($user->profile_picture) {
                Storage::disk('public')->delete($user->profile_picture);
            }

            $user->profile_picture = $request->file('profile_picture')->store('profile-pictures', 'public');
        }

        $user->save();

        if ($emailChangeRequested) {
            $user->notify(new VerifyNewEmailNotification($newEmail));

            return Redirect::route('profile.edit')->with('status', 'email-change-link-sent');
        }

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->activeMembership) {
            return back()->withErrors([
                'password' => 'Leave your house before deleting your account.',
            ]);
        }

        Auth::logout();

        $user->anonymise();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
