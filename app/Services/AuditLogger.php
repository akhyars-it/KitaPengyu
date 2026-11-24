<?php

namespace App\Services;

use App\Enums\SplitMethod;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\User;
use App\Support\Money;

class AuditLogger
{
    public function expenseCreated(Expense $expense, User $actor): AuditLog
    {
        return $this->record(
            $expense,
            $actor,
            'expense_created',
            'created this expense for '.Money::format($expense->amount_sen).' ('.$expense->split_method->value.' split)',
        );
    }

    public function expenseUpdated(
        Expense $expense,
        User $actor,
        int $previousAmountSen,
        SplitMethod $previousMethod,
    ): AuditLog {
        $changes = [];

        if ($previousAmountSen !== $expense->amount_sen) {
            $changes[] = 'the amount from '.Money::format($previousAmountSen).' to '.Money::format($expense->amount_sen);
        }

        if ($previousMethod !== $expense->split_method) {
            $changes[] = 'the split method from '.$previousMethod->value.' to '.$expense->split_method->value;
        }

        return $this->record(
            $expense,
            $actor,
            'expense_updated',
            $changes === [] ? 'updated this expense' : 'updated '.implode(' and ', $changes),
        );
    }

    public function paymentPending(ExpenseParticipant $participant, User $actor): AuditLog
    {
        $participant->loadMissing('expense');

        return $this->record(
            $participant->expense,
            $actor,
            'payment_pending',
            'marked their share as pending verification ('.Money::format($participant->amount_sen).')',
        );
    }

    public function paymentConfirmed(ExpenseParticipant $participant, User $actor): AuditLog
    {
        $participant->loadMissing('expense');

        return $this->record(
            $participant->expense,
            $actor,
            'payment_confirmed',
            'confirmed payment of '.Money::format($participant->amount_sen),
        );
    }

    public function paymentRejected(ExpenseParticipant $participant, User $actor): AuditLog
    {
        $participant->loadMissing('expense');

        return $this->record(
            $participant->expense,
            $actor,
            'payment_rejected',
            'rejected payment of '.Money::format($participant->amount_sen),
        );
    }

    /**
     * Written by the scheduler, so there is no human actor.
     */
    public function recurringExpenseGenerated(Expense $expense, Expense $template, int $departedCount, int $reassignedSen): AuditLog
    {
        $description = 'created this bill from the recurring schedule ('
            .Money::format($expense->amount_sen).', copied from '.$template->year_month.')';

        if ($departedCount > 0) {
            $description .= '. '.$departedCount.' housemate(s) who have left were removed from the split';
        }

        if ($reassignedSen > 0) {
            $description .= '. '.Money::format($reassignedSen).' of their share was assigned to the House Admin';
        }

        if ($departedCount > 0) {
            $description .= '; edit the bill to re-split it';
        }

        return $this->record($expense, null, 'expense_generated', $description);
    }

    private function record(Expense $expense, ?User $actor, string $action, string $description): AuditLog
    {
        return AuditLog::query()->create([
            'house_id' => $expense->house_id,
            'expense_id' => $expense->id,
            'user_id' => $actor?->id,
            'action' => $action,
            'description' => $description,
        ]);
    }
}
