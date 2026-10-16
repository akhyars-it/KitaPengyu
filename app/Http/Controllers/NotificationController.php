<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'notifications' => $user->unreadNotificationPayload(),
        ]);
    }

    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $item = $user->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return back();
    }
}
