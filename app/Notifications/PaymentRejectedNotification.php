<?php

namespace App\Notifications;

use App\Models\ExpenseParticipant;
use App\Models\User;
use App\Support\Money;
use Illuminate\Notifications\Notification;

class PaymentRejectedNotification extends Notification
{
    public function __construct(
        private ExpenseParticipant $participant,
        private User $actor,
    ) {
        $this->participant->loadMissing('expense');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $expense = $this->participant->expense;
        $amount = Money::format($this->participant->amount_sen);

        return [
            'message' => "{$this->actor->name} rejected your payment for {$expense->name} ({$amount}). Please mark it as paid again.",
            'expense_id' => $expense->id,
            'expense_name' => $expense->name,
            'amount_sen' => $this->participant->amount_sen,
            'amount' => $amount,
            'actor_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
        ];
    }
}
