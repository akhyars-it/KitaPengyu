<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Support\DocumentStorage;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ExpenseService
{
    public function __construct(
        private SplitCalculator $splits,
        private DocumentStorage $documents,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $responsibleUserIds
     * @param  array<int, string>  $customAmounts
     * @param  array<int, string>  $percentages
     */
    public function create(
        House $house,
        User $admin,
        array $attributes,
        array $responsibleUserIds,
        array $customAmounts = [],
        array $percentages = [],
    ): Expense {
        $this->assertActiveMembers($house, $responsibleUserIds);

        $amountSen = $attributes['amount_sen'];
        $method = SplitMethod::from($attributes['split_method']);
        $percentages = $method === SplitMethod::Percentage
            ? $this->assignedPercentages($responsibleUserIds, $percentages)
            : [];
        $shares = $this->shares($method, $amountSen, $responsibleUserIds, $admin->id, $customAmounts, $percentages);

        return DB::transaction(function () use ($house, $admin, $attributes, $shares, $percentages) {
            $expense = $house->expenses()->create([
                ...$attributes,
                'created_by' => $admin->id,
            ]);

            $this->syncParticipants($expense, $shares, $percentages);
            $this->audit->expenseCreated($expense, $admin);

            return $expense;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $responsibleUserIds
     * @param  array<int, string>  $customAmounts
     * @param  array<int, string>  $percentages
     */
    public function update(
        Expense $expense,
        House $house,
        User $admin,
        array $attributes,
        array $responsibleUserIds,
        array $customAmounts = [],
        array $percentages = [],
    ): Expense {
        if ($expense->isLocked()) {
            throw ValidationException::withMessages([
                'expense' => 'This expense cannot be edited because a payment has already been made.',
            ]);
        }

        $this->assertActiveMembers($house, $responsibleUserIds);

        $amountSen = $attributes['amount_sen'];
        $method = SplitMethod::from($attributes['split_method']);
        $percentages = $method === SplitMethod::Percentage
            ? $this->assignedPercentages($responsibleUserIds, $percentages)
            : [];
        $shares = $this->shares($method, $amountSen, $responsibleUserIds, $admin->id, $customAmounts, $percentages);
        $previousAmountSen = $expense->amount_sen;
        $previousMethod = $expense->split_method;

        return DB::transaction(function () use ($expense, $admin, $attributes, $shares, $percentages, $previousAmountSen, $previousMethod) {
            $expense->update($attributes);
            $expense->participants()->delete();
            $this->syncParticipants($expense, $shares, $percentages);

            $expense = $expense->refresh();
            $this->audit->expenseUpdated($expense, $admin, $previousAmountSen, $previousMethod);

            return $expense;
        });
    }

    public function delete(Expense $expense): void
    {
        if ($expense->isLocked()) {
            throw ValidationException::withMessages([
                'expense' => 'This expense cannot be deleted because a payment has already been made.',
            ]);
        }

        $expense->delete();
    }

    public function markPaid(ExpenseParticipant $participant, User $user, ?UploadedFile $paymentProof = null): void
    {
        abort_unless($participant->user_id === $user->id, 403);
        abort_unless($user->activeMembership?->house_id === $participant->expense->house_id, 403);

        if ($participant->payment_status !== PaymentStatus::Unpaid) {
            throw ValidationException::withMessages([
                'payment' => 'This share is not waiting to be marked as paid.',
            ]);
        }

        $payload = [
            'payment_status' => PaymentStatus::PendingVerification,
            'paid_at' => now(),
            'verified_by' => null,
            'verified_at' => null,
        ];

        if ($paymentProof !== null) {
            $payload['payment_proof_path'] = $this->documents->storeProof(
                $paymentProof,
                $this->exclusivelyOwnedProof($participant),
            );
        }

        $participant->update($payload);
        $this->audit->paymentPending($participant, $user);
    }

    public function confirm(ExpenseParticipant $participant, User $admin): void
    {
        if ($participant->payment_status !== PaymentStatus::PendingVerification) {
            throw ValidationException::withMessages([
                'payment' => 'Only pending payments can be confirmed.',
            ]);
        }

        $participant->update([
            'payment_status' => PaymentStatus::Paid,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
        $this->audit->paymentConfirmed($participant, $admin);
    }

    public function reject(ExpenseParticipant $participant, User $admin): void
    {
        if ($participant->payment_status !== PaymentStatus::PendingVerification) {
            throw ValidationException::withMessages([
                'payment' => 'Only pending payments can be rejected.',
            ]);
        }

        DB::transaction(function () use ($participant, $admin): void {
            $this->releaseAllocation($participant);

            // Only unlink the proof: a batch receipt is shared with other
            // shares and the payment row, so the file itself must stay.
            $participant->update([
                'payment_status' => PaymentStatus::Unpaid,
                'paid_at' => null,
                'verified_by' => null,
                'verified_at' => null,
                'payment_proof_path' => null,
            ]);
            $this->audit->paymentRejected($participant, $admin);
        });
    }

    /**
     * Detach a share from the batch payment it was submitted with.
     *
     * The parent payment's total is recalculated from what is left, and a
     * payment that no longer covers any share is removed. Receipt files are
     * never deleted here.
     */
    public function releaseAllocation(ExpenseParticipant $participant): void
    {
        $allocation = PaymentAllocation::query()
            ->where('expense_participant_id', $participant->id)
            ->first();

        if ($allocation === null) {
            return;
        }

        $payment = Payment::query()->whereKey($allocation->payment_id)->lockForUpdate()->first();
        $allocation->delete();

        if ($payment === null) {
            return;
        }

        $remaining = $payment->paymentAllocations()->get();

        if ($remaining->isEmpty()) {
            $payment->delete();

            return;
        }

        $payment->update([
            'amount' => Money::fromSen((int) $remaining->sum(
                fn (PaymentAllocation $item) => Money::toSen((string) $item->allocated_amount),
            )),
        ]);
    }

    public function markInactivePaid(ExpenseParticipant $participant, User $admin, House $house): void
    {
        if ($participant->payment_status !== PaymentStatus::Unpaid) {
            throw ValidationException::withMessages([
                'payment' => 'Only unpaid inactive shares can be marked paid for record-keeping.',
            ]);
        }

        $membership = $house->members()->where('user_id', $participant->user_id)->first();

        if ($membership === null || $membership->isActive()) {
            throw ValidationException::withMessages([
                'payment' => 'This housemate is still active. They must mark the share as paid themselves.',
            ]);
        }

        $participant->update([
            'payment_status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
    }

    /**
     * The share's current proof path, but only when nothing else points at
     * the same file, so replacing it can never delete a shared receipt.
     */
    private function exclusivelyOwnedProof(ExpenseParticipant $participant): ?string
    {
        $path = $participant->payment_proof_path;

        if ($path === null || $path === '') {
            return null;
        }

        $shared = ExpenseParticipant::query()
            ->where('payment_proof_path', $path)
            ->whereKeyNot($participant->id)
            ->exists()
            || Payment::query()->where('receipt_path', $path)->exists();

        return $shared ? null : $path;
    }

    /**
     * @param  list<int>  $responsibleUserIds
     * @param  array<int, string>  $customAmounts
     * @param  array<int, string>  $percentages
     * @return array<int, int>
     */
    private function shares(
        SplitMethod $method,
        int $amountSen,
        array $responsibleUserIds,
        int $adminUserId,
        array $customAmounts,
        array $percentages,
    ): array {
        try {
            if ($method === SplitMethod::Equal) {
                return $this->splits->equal($amountSen, $responsibleUserIds, $adminUserId);
            }

            if ($method === SplitMethod::Percentage) {
                return $this->splits->percentage($amountSen, $percentages, $adminUserId);
            }

            $customSen = [];

            foreach ($customAmounts as $userId => $amount) {
                if ($amount === null || $amount === '') {
                    continue;
                }

                if (! in_array((int) $userId, $responsibleUserIds, true)) {
                    throw new InvalidArgumentException('Custom amounts can only be assigned to the selected housemates.');
                }

                $customSen[(int) $userId] = Money::toSen((string) $amount);
            }

            return $this->splits->custom($amountSen, $customSen);
        } catch (InvalidArgumentException $exception) {
            $key = $method === SplitMethod::Percentage ? 'percentages' : 'participants';

            throw ValidationException::withMessages([
                $key => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<int, int>  $shares
     * @param  array<int, string>  $percentages
     */
    private function syncParticipants(Expense $expense, array $shares, array $percentages = []): void
    {
        $storedPercentages = [];

        foreach ($percentages as $userId => $percentage) {
            if ($percentage === null || $percentage === '') {
                continue;
            }

            $storedPercentages[(int) $userId] = $percentage;
        }

        foreach ($shares as $userId => $amountSen) {
            ExpenseParticipant::query()->create([
                'expense_id' => $expense->id,
                'user_id' => $userId,
                'amount_sen' => $amountSen,
                'percentage' => $storedPercentages[$userId] ?? null,
                'payment_status' => PaymentStatus::Unpaid,
            ]);
        }
    }

    /**
     * @param  list<int>  $responsibleUserIds
     * @param  array<int, string>  $percentages
     * @return array<int, string>
     */
    private function assignedPercentages(array $responsibleUserIds, array $percentages): array
    {
        $assigned = [];

        foreach ($responsibleUserIds as $userId) {
            $percentage = $percentages[$userId] ?? $percentages[(string) $userId] ?? null;

            if ($percentage === null || $percentage === '') {
                continue;
            }

            $assigned[(int) $userId] = (string) $percentage;
        }

        return $assigned;
    }

    /**
     * @param  list<int>  $userIds
     */
    private function assertActiveMembers(House $house, array $userIds): void
    {
        $activeIds = $house->activeMembers()->pluck('user_id')->all();

        foreach ($userIds as $userId) {
            if (! in_array($userId, $activeIds, true)) {
                throw ValidationException::withMessages([
                    'responsible_user_ids' => 'You can only assign active housemates to an expense.',
                ]);
            }
        }
    }
}
