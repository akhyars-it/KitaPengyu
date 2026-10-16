<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user?->loadMissing('activeMembership.house');
        $membership = $user?->activeMembership;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at,
                    'profile_picture_url' => $user->profile_picture
                        ? asset('storage/'.$user->profile_picture)
                        : null,
                ] : null,
            ],
            'house' => $membership && ! $membership->house->isArchived() ? [
                'id' => $membership->house->id,
                'name' => $membership->house->name,
                'role' => $membership->role->value,
                'is_admin' => $membership->isAdmin(),
                'payment_instructions' => $membership->house->payment_instructions,
                'description' => $membership->house->description,
            ] : null,
            'flash' => [
                'status' => $request->session()->get('status'),
            ],
            'unread_notifications' => $user?->unreadNotificationPayload() ?? [],
        ];
    }
}
