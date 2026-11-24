<?php

namespace App\Http\Controllers;

use App\Models\HouseMember;
use App\Models\User;
use App\Support\Avatars;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AvatarController extends Controller
{
    /**
     * Only the user and people who share (or shared) a house with them can
     * see their profile picture.
     */
    public function __invoke(Request $request, User $user, Avatars $avatars): StreamedResponse
    {
        $viewer = $request->user();

        abort_unless(
            $viewer->is($user) || $this->sharesAHouse($viewer, $user),
            404,
        );

        abort_if($user->profile_picture === null, 404);

        return $avatars->response($user->profile_picture) ?? abort(404);
    }

    private function sharesAHouse(User $viewer, User $user): bool
    {
        return HouseMember::query()
            ->where('user_id', $user->getKey())
            ->whereIn('house_id', HouseMember::query()->where('user_id', $viewer->getKey())->select('house_id'))
            ->exists();
    }
}
