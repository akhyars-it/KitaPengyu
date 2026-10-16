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

    private function record(Expense $expense, User $actor, string $action, string $description): AuditLog
    {
        return AuditLog::query()->create([
            'house_id' => $expense->house_id,
            'expense_id' => $expense->id,
            'user_id' => $actor->id,
            'action' => $action,
            'description' => $description,
        ]);
    }
}
