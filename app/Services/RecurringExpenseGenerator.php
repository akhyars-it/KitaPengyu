<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class RecurringExpenseGenerator
{
    /**
     * Clone due recurring expenses into the current month.
     */
    public function generate(?CarbonInterface $asOf = null): int
    {
        $asOf = ($asOf ?? now('Asia/Kuala_Lumpur'))
            ->copy()
            ->timezone('Asia/Kuala_Lumpur')
            ->startOfDay();

        $targetMonth = $asOf->format('Y-m');
        $day = $asOf->day;

        $sources = Expense::query()
            ->where('is_recurring', true)
            ->where('recurrence_day_of_month', $day)
            ->where('year_month', '<', $targetMonth)
            ->with('participants')
            ->orderByDesc('year_month')
            ->orderByDesc('id')
            ->get()
            ->unique(fn (Expense $expense) => $expense->house_id.'|'.$expense->name.'|'.$expense->recurrence_day_of_month);

        $created = 0;

        foreach ($sources as $source) {
            if ($this->alreadyGenerated($source, $targetMonth)) {
                continue;
            }

            $this->cloneForMonth($source, $targetMonth, $asOf);
            $created++;
        }

        return $created;
    }

    private function alreadyGenerated(Expense $source, string $targetMonth): bool
    {
        return Expense::query()
            ->where('house_id', $source->house_id)
            ->where('year_month', $targetMonth)
            ->where('name', $source->name)
            ->where('is_recurring', true)
            ->where('recurrence_day_of_month', $source->recurrence_day_of_month)
            ->exists();
    }

    private function cloneForMonth(Expense $source, string $targetMonth, CarbonInterface $asOf): Expense
    {
        return DB::transaction(function () use ($source, $targetMonth, $asOf) {
            $clone = $source->replicate([
                'receipt_path',
                'year_month',
                'due_date',
            ]);
            $clone->year_month = $targetMonth;
            $clone->receipt_path = null;
            $clone->due_date = $this->dueDateForMonth($source, $asOf);
            $clone->save();

            foreach ($source->participants as $participant) {
                ExpenseParticipant::query()->create([
                    'expense_id' => $clone->id,
                    'user_id' => $participant->user_id,
                    'amount_sen' => $participant->amount_sen,
                    'percentage' => $participant->percentage,
                    'payment_status' => PaymentStatus::Unpaid,
                    'paid_at' => null,
                    'verified_by' => null,
                    'verified_at' => null,
                    'payment_proof_path' => null,
                ]);
            }

            return $clone;
        });
    }

    private function dueDateForMonth(Expense $source, CarbonInterface $asOf): ?string
    {
        if ($source->due_date === null) {
            return null;
        }

        $day = min(
            (int) ($source->recurrence_day_of_month ?? $source->due_date->day),
            $asOf->copy()->endOfMonth()->day,
        );

        return $asOf->copy()->day($day)->toDateString();
    }
}
