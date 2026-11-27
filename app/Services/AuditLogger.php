<?php

namespace App\Services;

use App\Enums\SplitMethod;
use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\DepositDeduction;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the house audit trail. Every financial and membership change goes
 * through here. Descriptions read as "<actor> <description>"; structured
 * details go in properties.
 */
class AuditLogger
{
    public function expenseCreated(Expense $expense, User $actor): AuditLog
    {
        return $this->forExpense(
            $expense,
            $actor,
            'expense_created',
            'created this expense for '.Money::format($expense->amount_sen).' ('.$expense->split_method->value.' split)',
            ['amount_sen' => $expense->amount_sen, 'split_method' => $expense->split_method->value],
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

        return $this->forExpense(
            $expense,
            $actor,
            'expense_updated',
            $changes === [] ? 'updated this expense' : 'updated '.implode(' and ', $changes),
            [
                'previous_amount_sen' => $previousAmountSen,
                'amount_sen' => $expense->amount_sen,
                'previous_split_method' => $previousMethod->value,
                'split_method' => $expense->split_method->value,
            ],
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

        return $this->forExpense($expense, null, 'expense_generated', $description, [
            'template_expense_id' => $template->id,
            'departed_count' => $departedCount,
            'reassigned_sen' => $reassignedSen,
        ]);
    }

    public function paymentPending(ExpenseParticipant $participant, User $actor): AuditLog
    {
        return $this->forShare(
            $participant,
            $actor,
            'payment_pending',
            'marked their share as pending verification ('.Money::format($participant->amount_sen).')',
        );
    }

    public function paymentConfirmed(ExpenseParticipant $participant, User $actor): AuditLog
    {
        return $this->forShare($participant, $actor, 'payment_confirmed', 'confirmed payment of '.Money::format($participant->amount_sen));
    }

    public function paymentRejected(ExpenseParticipant $participant, User $actor): AuditLog
    {
        return $this->forShare($participant, $actor, 'payment_rejected', 'rejected payment of '.Money::format($participant->amount_sen));
    }

    /**
     * An admin recorded a departed housemate's unpaid share as settled.
     * No money was received in the app, so this is a write-off.
     */
    public function shareWrittenOff(ExpenseParticipant $participant, User $admin): AuditLog
    {
        $participant->loadMissing('user');

        return $this->forShare(
            $participant,
            $admin,
            'share_written_off',
            'marked '.$participant->user->name.'\'s share of '.Money::format($participant->amount_sen)
                .' as paid after they left the house (no payment received in Rumah)',
        );
    }

    public function depositRecorded(Deposit $deposit, User $admin): AuditLog
    {
        $deposit->loadMissing('user');

        return $this->record(
            $deposit->house_id,
            $admin,
            'deposit_recorded',
            'recorded a '.Money::format($deposit->amount_sen).' deposit ('.$deposit->name.') for '.$deposit->user->name,
            $deposit,
            ['amount_sen' => $deposit->amount_sen, 'tenant_user_id' => $deposit->user_id],
        );
    }

    /**
     * @param  array{name: string, amount_sen: int}  $before
     */
    public function depositUpdated(Deposit $deposit, array $before, User $admin): AuditLog
    {
        $deposit->loadMissing('user');

        return $this->record(
            $deposit->house_id,
            $admin,
            'deposit_updated',
            'updated '.$deposit->user->name.'\'s '.$deposit->name.' deposit to '.Money::format($deposit->amount_sen),
            $deposit,
            [
                'old' => $before,
                'new' => ['name' => $deposit->name, 'amount_sen' => $deposit->amount_sen],
            ],
        );
    }

    public function depositDeducted(Deposit $deposit, DepositDeduction $deduction, User $admin): AuditLog
    {
        return $this->record(
            $deposit->house_id,
            $admin,
            'deposit_deducted',
            'deducted '.Money::format($deduction->amount_sen).' from '.$deposit->name.': '.$deduction->description,
            $deposit,
            [
                'deduction_id' => $deduction->id,
                'amount_sen' => $deduction->amount_sen,
                'net_refundable_sen' => $deposit->netRefundableSen(),
            ],
        );
    }

    public function depositClosed(Deposit $deposit, User $admin): AuditLog
    {
        $deposit->loadMissing('user');
        $refunded = $deposit->status->value === 'refunded';

        return $this->record(
            $deposit->house_id,
            $admin,
            $refunded ? 'deposit_refunded' : 'deposit_forfeited',
            ($refunded ? 'refunded ' : 'forfeited ')
                .Money::format($deposit->netRefundableSen()).' of '.$deposit->user->name.'\'s '.$deposit->name,
            $deposit,
            [
                'amount_sen' => $deposit->amount_sen,
                'deducted_sen' => $deposit->deductedSen(),
                'net_refundable_sen' => $deposit->netRefundableSen(),
            ],
        );
    }

    public function houseCreated(House $house, User $actor): AuditLog
    {
        return $this->record($house->id, $actor, 'house_created', 'created the house '.$house->name, $house);
    }

    public function memberJoined(HouseMember $member, User $actor, bool $rejoined): AuditLog
    {
        return $this->record(
            $member->house_id,
            $actor,
            'member_joined',
            $rejoined ? 'rejoined the house' : 'joined the house',
            $member,
            ['rejoined' => $rejoined],
        );
    }

    public function memberLeft(HouseMember $member, User $actor, bool $archivedHouse): AuditLog
    {
        return $this->record(
            $member->house_id,
            $actor,
            'member_left',
            $archivedHouse ? 'left the house as its last member, which archived it' : 'left the house',
            $member,
            ['archived_house' => $archivedHouse],
        );
    }

    public function memberRemoved(HouseMember $member, User $admin): AuditLog
    {
        $member->loadMissing('user');

        return $this->record($member->house_id, $admin, 'member_removed', 'removed '.$member->user->name.' from the house', $member);
    }

    public function adminTransferred(HouseMember $from, HouseMember $to, User $actor): AuditLog
    {
        $to->loadMissing('user');

        return $this->record(
            $to->house_id,
            $actor,
            'admin_transferred',
            'transferred the House Admin role to '.$to->user->name,
            $to,
            ['from_user_id' => $from->user_id, 'to_user_id' => $to->user_id],
        );
    }

    public function houseCodeRegenerated(House $house, User $admin): AuditLog
    {
        return $this->record($house->id, $admin, 'house_code_regenerated', 'generated a new house code', $house);
    }

    public function houseCodeDisabled(House $house, User $admin): AuditLog
    {
        return $this->record($house->id, $admin, 'house_code_disabled', 'disabled the house code', $house);
    }

    private function forShare(ExpenseParticipant $participant, User $actor, string $action, string $description): AuditLog
    {
        $participant->loadMissing('expense');

        return $this->forExpense($participant->expense, $actor, $action, $description, [
            'participant_id' => $participant->id,
            'participant_user_id' => $participant->user_id,
            'amount_sen' => $participant->amount_sen,
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function forExpense(Expense $expense, ?User $actor, string $action, string $description, array $properties = []): AuditLog
    {
        return $this->record($expense->house_id, $actor, $action, $description, $expense, $properties, $expense->id);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function record(
        int $houseId,
        ?User $actor,
        string $action,
        string $description,
        Model $subject,
        array $properties = [],
        ?int $expenseId = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'house_id' => $houseId,
            'expense_id' => $expenseId,
            'user_id' => $actor?->id,
            'action' => $action,
            'description' => mb_strimwidth($description, 0, 255, '…'),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'properties' => $properties === [] ? null : $properties,
        ]);
    }
}
