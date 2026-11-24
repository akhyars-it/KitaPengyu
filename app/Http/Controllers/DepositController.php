<?php

namespace App\Http\Controllers;

use App\Enums\DepositStatus;
use App\Http\Requests\Deposit\StoreDepositDeductionRequest;
use App\Http\Requests\Deposit\StoreDepositRequest;
use App\Models\Deposit;
use App\Models\House;
use App\Models\HouseMember;
use App\Services\AuditLogger;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class DepositController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        /** @var HouseMember $membership */
        $membership = $request->attributes->get('membership');

        $deposits = $house->deposits()
            ->with(['user', 'deductions'])
            ->when(
                ! $membership->isAdmin(),
                fn ($query) => $query->where('user_id', $request->user()->id),
            )
            ->latest()
            ->get()
            ->map(fn (Deposit $deposit) => [
                'id' => $deposit->id,
                'name' => $deposit->name,
                'user_id' => $deposit->user_id,
                'user_name' => $deposit->user->name,
                'amount_sen' => $deposit->amount_sen,
                'deducted_sen' => $deposit->deductedSen(),
                'net_refundable_sen' => $deposit->netRefundableSen(),
                'status' => $deposit->status->value,
                'frozen' => ! $deposit->isHeld(),
                'deductions' => $deposit->deductions->map(fn ($deduction) => [
                    'id' => $deduction->id,
                    'amount_sen' => $deduction->amount_sen,
                    'description' => $deduction->description,
                ])->values(),
            ]);

        return Inertia::render('Deposits/Index', [
            'deposits' => $deposits,
            'deposit_members' => $membership->isAdmin()
                ? $house->activeMembers()->with('user')->get()->map(fn (HouseMember $member) => [
                    'id' => $member->user_id,
                    'name' => $member->user->name,
                ])->values()
                : [],
        ]);
    }

    public function store(StoreDepositRequest $request): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        $amountSen = Money::toSen($request->string('amount')->toString());

        if ($amountSen < 1) {
            throw ValidationException::withMessages([
                'amount' => 'Deposit amount must be at least 1 sen.',
            ]);
        }

        DB::transaction(function () use ($house, $request, $amountSen): void {
            $deposit = Deposit::query()->create([
                'house_id' => $house->id,
                'user_id' => $request->integer('user_id'),
                'name' => $request->validated('name') ?: 'Security deposit',
                'amount_sen' => $amountSen,
                'status' => DepositStatus::Held,
            ]);

            $this->audit->depositRecorded($deposit, $request->user());
        });

        return back()->with('status', 'Deposit recorded as held.');
    }

    public function storeDeduction(StoreDepositDeductionRequest $request, Deposit $deposit): RedirectResponse
    {
        $this->assertHouseDeposit($request, $deposit);

        $amountSen = Money::toSen($request->string('amount')->toString());

        if ($amountSen < 1) {
            throw ValidationException::withMessages([
                'amount' => 'Deduction amount must be at least 1 sen.',
            ]);
        }

        DB::transaction(function () use ($deposit, $amountSen, $request): void {
            // Lock the deposit so parallel deductions or a refund cannot both
            // pass the checks below against the same remaining balance.
            $locked = Deposit::query()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isHeld()) {
                throw ValidationException::withMessages([
                    'deposit' => 'Deductions are frozen after a deposit is refunded or forfeited.',
                ]);
            }

            if ($amountSen > $locked->netRefundableSen()) {
                throw ValidationException::withMessages([
                    'amount' => 'Deduction cannot exceed the remaining refundable amount.',
                ]);
            }

            $deduction = $locked->deductions()->create([
                'amount_sen' => $amountSen,
                'description' => $request->string('description')->toString(),
            ]);

            $this->audit->depositDeducted($locked, $deduction, $request->user());
        });

        return back()->with('status', 'Deduction recorded.');
    }

    public function receipt(Request $request, Deposit $deposit): HttpResponse
    {
        $this->assertHouseDeposit($request, $deposit);

        $membership = $request->attributes->get('membership');
        abort_unless($membership->isAdmin() || $deposit->user_id === $request->user()->id, 403);
        abort_unless(in_array($deposit->status, [DepositStatus::Refunded, DepositStatus::Forfeited], true), 404);

        $deposit->load(['house', 'user', 'deductions']);

        return Pdf::loadView('deposits.receipt', [
            'houseName' => $deposit->house->name,
            'tenantName' => $deposit->user->name,
            'depositName' => $deposit->name !== '' ? $deposit->name : 'Security deposit',
            'originalAmount' => Money::format($deposit->amount_sen),
            'deductions' => $deposit->deductions,
            'finalRefundedAmount' => Money::format($deposit->netRefundableSen()),
        ])->download('deposit-receipt-'.$deposit->id.'.pdf');
    }

    public function refund(Request $request, Deposit $deposit): RedirectResponse
    {
        $this->transition($request, $deposit, DepositStatus::Refunded);

        return back()->with('status', 'Deposit refunded.');
    }

    public function forfeit(Request $request, Deposit $deposit): RedirectResponse
    {
        $this->transition($request, $deposit, DepositStatus::Forfeited);

        return back()->with('status', 'Deposit forfeited.');
    }

    private function transition(Request $request, Deposit $deposit, DepositStatus $status): void
    {
        $this->assertHouseDeposit($request, $deposit);
        abort_unless($request->attributes->get('membership')->isAdmin(), 403);

        DB::transaction(function () use ($deposit, $status, $request): void {
            $locked = Deposit::query()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isHeld()) {
                throw ValidationException::withMessages([
                    'deposit' => 'Only held deposits can be refunded or forfeited.',
                ]);
            }

            $locked->update(['status' => $status]);
            $this->audit->depositClosed($locked, $request->user());
        });
    }

    private function assertHouseDeposit(Request $request, Deposit $deposit): void
    {
        abort_unless($deposit->house_id === $request->attributes->get('house')->id, 404);
    }
}
