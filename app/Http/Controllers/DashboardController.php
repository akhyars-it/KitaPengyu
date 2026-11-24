<?php

namespace App\Http\Controllers;

use App\Enums\DepositStatus;
use App\Enums\PaymentStatus;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        /** @var HouseMember $membership */
        $membership = $request->attributes->get('membership');

        $month = $this->resolveMonth($request->string('month')->toString());

        // Every member (active or left) with their user, loaded once. It
        // feeds participant names, the housemate summary and the member count.
        $members = $house->members()->with('user')->get();
        $membersByUserId = $members->keyBy('user_id');

        $expenses = $house->expenses()
            ->where('year_month', $month)
            ->with('participants')
            ->orderBy('created_at')
            ->get();

        $this->attachParticipantUsers($expenses, $membersByUserId);

        $householdTotal = (int) $expenses->sum('amount_sen');
        $paidTotal = (int) $expenses->sum(
            fn (Expense $expense) => $expense->participants
                ->where('payment_status', PaymentStatus::Paid)
                ->sum('amount_sen')
        );

        $myShares = $expenses->flatMap(
            fn (Expense $expense) => $expense->participants->where('user_id', $request->user()->id)
        );

        $expensePayload = $expenses->map(function (Expense $expense) use ($request, $membership, $membersByUserId) {
            $mine = $expense->participants->firstWhere('user_id', $request->user()->id);

            return [
                'id' => $expense->id,
                'name' => $expense->name,
                'category' => $expense->category,
                'amount_sen' => $expense->amount_sen,
                'locked' => $expense->participants->contains(
                    fn ($participant) => $participant->payment_status !== PaymentStatus::Unpaid
                ),
                'my_share_sen' => $mine?->amount_sen,
                'my_status' => $mine?->payment_status->value,
                'share' => $mine === null ? null : [
                    'id' => $mine->id,
                    'amount_sen' => $mine->amount_sen,
                    'status' => $mine->payment_status->value,
                ],
                'unpaid_count' => $expense->participants
                    ->filter(fn ($participant) => $participant->payment_status !== PaymentStatus::Paid)
                    ->count(),
                'participants' => $membership->isAdmin()
                    ? $expense->participants->map(function ($participant) use ($membersByUserId) {
                        $member = $membersByUserId->get($participant->user_id);

                        return [
                            'id' => $participant->id,
                            'name' => $participant->user->name,
                            'inactive' => $member === null || ! $member->isActive(),
                            'amount_sen' => $participant->amount_sen,
                            'status' => $participant->payment_status->value,
                        ];
                    })->values()
                    : [],
            ];
        });

        $housemateSummary = $membership->isAdmin()
            ? $members->map(function (HouseMember $member) use ($expenses) {
                $shares = $expenses->flatMap(
                    fn (Expense $expense) => $expense->participants->where('user_id', $member->user_id)
                );
                $total = (int) $shares->sum('amount_sen');
                $paid = (int) $shares->where('payment_status', PaymentStatus::Paid)->sum('amount_sen');

                return [
                    'id' => $member->id,
                    'name' => $member->user->name,
                    'inactive' => ! $member->isActive(),
                    'role' => $member->role->value,
                    'total_sen' => $total,
                    'paid_sen' => $paid,
                    'outstanding_sen' => $total - $paid,
                ];
            })
            : [];

        $availableMonths = $house->expenses()
            ->select('year_month')
            ->distinct()
            ->orderBy('year_month')
            ->pluck('year_month')
            ->all();

        if (! in_array($month, $availableMonths, true)) {
            $availableMonths[] = $month;
            sort($availableMonths);
        }

        $heldDeposits = $house->deposits()
            ->where('status', DepositStatus::Held)
            ->withSum('deductions', 'amount_sen')
            ->get();

        $netHeld = fn (Deposit $deposit) => $deposit->netRefundableSen();

        return Inertia::render('Dashboard', [
            'month' => $month,
            'months' => $availableMonths,
            'summary' => [
                'household_total_sen' => $householdTotal,
                'household_paid_sen' => $paidTotal,
                'household_outstanding_sen' => $householdTotal - $paidTotal,
                'my_total_sen' => (int) $myShares->sum('amount_sen'),
                'my_paid_sen' => (int) $myShares->where('payment_status', PaymentStatus::Paid)->sum('amount_sen'),
                'my_outstanding_sen' => (int) $myShares->filter(fn ($share) => $share->isOutstanding())->sum('amount_sen'),
                'unpaid_expense_count' => $expenses
                    ->filter(fn (Expense $expense) => $expense->participants->contains(
                        fn ($participant) => $participant->payment_status !== PaymentStatus::Paid
                    ))
                    ->count(),
                'member_count' => $members->filter(fn (HouseMember $member) => $member->isActive())->count(),
                'members_paid_count' => collect($housemateSummary)->where('outstanding_sen', 0)->where('inactive', false)->count(),
                'members_outstanding_count' => collect($housemateSummary)->where('outstanding_sen', '>', 0)->where('inactive', false)->count(),
            ],
            'expenses' => $expensePayload,
            'housemates' => $housemateSummary,
            'my_deposit' => (int) $heldDeposits->where('user_id', $request->user()->id)->sum($netHeld),
            'total_held_deposits' => $membership->isAdmin()
                ? (int) $heldDeposits->sum($netHeld)
                : 0,
        ]);
    }

    /**
     * Give each share its user from the already-loaded members instead of
     * querying users again. Any share whose user is not a member of this
     * house (possible in data from before custom splits were restricted) is
     * loaded in one extra query rather than breaking the page.
     *
     * @param  EloquentCollection<int, Expense>  $expenses
     * @param  Collection<int, HouseMember>  $membersByUserId
     */
    private function attachParticipantUsers(EloquentCollection $expenses, Collection $membersByUserId): void
    {
        $shares = $expenses->flatMap(fn (Expense $expense) => $expense->participants);

        $missingIds = $shares->pluck('user_id')->unique()
            ->reject(fn (int $userId) => $membersByUserId->has($userId))
            ->values();
        $outsiders = $missingIds->isEmpty()
            ? collect()
            : User::query()->whereIn('id', $missingIds)->get()->keyBy('id');

        foreach ($shares as $share) {
            $user = $membersByUserId->get($share->user_id)->user ?? $outsiders->get($share->user_id);

            if ($user !== null) {
                $share->setRelation('user', $user);
            }
        }
    }

    private function resolveMonth(string $month): string
    {
        if (preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            return $month;
        }

        return Carbon::now('Asia/Kuala_Lumpur')->format('Y-m');
    }
}
