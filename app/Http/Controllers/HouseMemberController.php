<?php

namespace App\Http\Controllers;

use App\Enums\MemberStatus;
use App\Enums\PaymentStatus;
use App\Http\Requests\HouseMember\UpdateHouseMemberRequest;
use App\Models\House;
use App\Models\HouseMember;
use App\Services\HouseMembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HouseMemberController extends Controller
{
    public function index(Request $request, HouseMembershipService $memberships): Response
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        $membership = $request->attributes->get('membership');

        $members = $house->members()
            ->with('user')
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [MemberStatus::Active->value])
            ->orderBy('joined_at')
            ->get()
            ->map(function (HouseMember $member) use ($house) {
                $outstanding = $member->user->expenseParticipations()
                    ->whereHas('expense', fn ($query) => $query->where('house_id', $house->id))
                    ->whereIn('payment_status', [
                        PaymentStatus::Unpaid,
                        PaymentStatus::PendingVerification,
                    ])
                    ->sum('amount_sen');

                return [
                    'id' => $member->id,
                    'user_id' => $member->user_id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                    'profile_picture_url' => $member->user->profile_picture
                        ? asset('storage/'.$member->user->profile_picture)
                        : null,
                    'role' => $member->role->value,
                    'status' => $member->status->value,
                    'joined_at' => $member->joined_at?->toDateString(),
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

        $memberships->remove($member, $house);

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
            'member_id' => ['required', 'integer', 'exists:house_members,id'],
        ]);

        $to = HouseMember::query()->where('house_id', $house->id)->findOrFail($validated['member_id']);

        $memberships->transferAdmin($house, $from, $to);

        return back()->with('status', 'Admin role transferred.');
    }
}
