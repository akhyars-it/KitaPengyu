<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Collection;
use LogicException;

/**
 * The batch-payment ledger invariant: a payment's amount_sen equals the
 * sum of its allocations, and each allocation equals the share it pays.
 */
class PaymentReconciler
{
    /**
     * Throw if the payment does not balance. Call inside the transaction
     * that changed it so an imbalance rolls the change back.
     */
    public function assertBalanced(Payment $payment): void
    {
        $problem = $this->problemWith($payment);

        if ($problem !== null) {
            throw new LogicException("Payment {$payment->id} does not reconcile: {$problem}");
        }
    }

    /**
     * @return Collection<int, string> payment id => problem
     */
    public function mismatches(): Collection
    {
        $problems = collect();

        Payment::query()->with('paymentAllocations.expenseParticipant')->chunkById(200, function ($payments) use ($problems): void {
            foreach ($payments as $payment) {
                $problem = $this->problemWith($payment);

                if ($problem !== null) {
                    $problems->put($payment->id, $problem);
                }
            }
        });

        return $problems;
    }

    private function problemWith(Payment $payment): ?string
    {
        $allocations = $payment->paymentAllocations()->with('expenseParticipant')->get();
        $allocated = (int) $allocations->sum('allocated_amount_sen');

        if ($allocated !== $payment->amount_sen) {
            return "allocations total {$allocated} sen but the payment is {$payment->amount_sen} sen";
        }

        foreach ($allocations as $allocation) {
            $share = $allocation->expenseParticipant;

            if ($share !== null && $share->amount_sen !== $allocation->allocated_amount_sen) {
                return "allocation {$allocation->id} is {$allocation->allocated_amount_sen} sen but share {$share->id} is {$share->amount_sen} sen";
            }
        }

        return null;
    }
}
