<?php

namespace App\Http\Controllers;

use App\Enums\MemberStatus;
use App\Enums\PaymentStatus;
use App\Http\Requests\HouseMember\UpdateHouseMemberRequest;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\HouseMember;
use App\Services\HouseMembershipService;
use App\Support\Avatars;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HouseMemberController extends Controller
{
    public function index(Request $request, HouseMembershipService $memberships, Avatars $avatars): Response
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        $membership = $request->attributes->get('membership');

        // One grouped query for every member's outstanding total.
        $outstandingByUser = ExpenseParticipant::query()
            ->whereHas('expense', fn ($query) => $query->where('house_id', $house->id))
            ->whereIn('payment_status', [PaymentStatus::Unpaid, PaymentStatus::PendingVerification])
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(amount_sen) as outstanding_sen')
            ->pluck('outstanding_sen', 'user_id');

        $members = $house->members()
            ->with('user')
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [MemberStatus::Active->value])
            ->orderBy('joined_at')
            ->get()
            ->map(function (HouseMember $member) use ($avatars, $outstandingByUser) {
                $outstanding = $outstandingByUser->get($member->user_id, 0);

                return [
                    'id' => $member->id,
                    'user_id' => $member->user_id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                    'profile_picture_url' => $avatars->url($member->user),
                    'role' => $member->role->value,
                    'status' => $member->status->value,
                    'joined_at' => $member->joined_at->toDateString(),
                    'outstanding_sen' => (int) $outstanding,
                    'room_type' => $member->room_type,
                    'residence_start_date' => $member->residence_start_date?->toDateString(),
                    'contract_end_date' => $member->contract_end_date?->toDateString(),
                    'parking_lot_number' => $member->parking_lot_number,
                ];
            });

        return Inertia::render('Housemates/Index', [
            'members' => $members,
            'has_outstanding' => $memberships->hasOutstandingBalance($request->user(), $house),
            'can_leave_without_transfer' => $membership->isAdmin()
                ? $house->activeMembers()->count() === 1
                : true,
        ]);
    }

    public function update(UpdateHouseMemberRequest $request, HouseMember $member): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        abort_unless($member->house_id === $house->id, 404);

        $member->update($request->validated());

        return back()->with('status', 'Tenant details saved.');
    }

    public function destroy(Request $request, HouseMember $member, HouseMembershipService $memberships): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        $this->authorize('manageMembers', $house);

        $memberships->remove($member, $house, $request->user());

        return back()->with('status', 'Housemate removed. Historical payment records were kept.');
    }

    public function transfer(Request $request, HouseMembershipService $memberships): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        /** @var HouseMember $from */
        $from = $request->attributes->get('membership');
        $this->authorize('manageMembers', $house);

        $validated = $request->validate([
            // Scoped to this house, so other houses' member ids look the
            // same as ids that do not exist.
            'member_id' => [
                'required',
                'integer',
                Rule::exists('house_members', 'id')->where('house_id', $house->id),
            ],
        ]);

        $to = HouseMember::query()->where('house_id', $house->id)->findOrFail($validated['member_id']);

        $memberships->transferAdmin($house, $from, $to);

        return back()->with('status', 'Admin role transferred.');
    }
}
