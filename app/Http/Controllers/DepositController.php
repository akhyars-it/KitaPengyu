<?php

namespace App\Http\Controllers;

use App\Enums\DepositStatus;
use App\Http\Requests\Deposit\StoreDepositRequest;
use App\Models\Deposit;
use App\Models\House;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DepositController extends Controller
{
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

        Deposit::query()->create([
            'house_id' => $house->id,
            'user_id' => $request->integer('user_id'),
            'amount_sen' => $amountSen,
            'status' => DepositStatus::Held,
        ]);

        return back()->with('status', 'Deposit recorded as held.');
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
        abort_unless($deposit->house_id === $request->attributes->get('house')->id, 404);
        abort_unless($request->attributes->get('membership')->isAdmin(), 403);

        if (! $deposit->isHeld()) {
            throw ValidationException::withMessages([
                'deposit' => 'Only held deposits can be refunded or forfeited.',
            ]);
        }

        $deposit->update([
            'status' => $status,
        ]);
    }
}
