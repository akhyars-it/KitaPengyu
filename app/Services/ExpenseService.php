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
use Throwable;

class ExpenseService
{
    public function __construct(
        private SplitCalculator $splits,
        private DocumentStorage $documents,
        private AuditLogger $audit,
        private PaymentReconciler $reconciler,
        private RecurringSeriesService $recurringSeries,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $responsibleUserIds
     * @param  array<int|string, string|null>  $customAmounts
     * @param  array<int|string, string|null>  $percentages
     */
    public function create(
        House $house,
        User $admin,
        array $attributes,
        array $responsibleUserIds,
        array $customAmounts = [],
        array $percentages = [],
        ?UploadedFile $receipt = null,
    ): Expense {
        $this->assertActiveMembers($house, $responsibleUserIds);

        $amountSen = $attributes['amount_sen'];
        $method = SplitMethod::from($attributes['split_method']);
        $percentages = $method === SplitMethod::Percentage
            ? $this->assignedPercentages($responsibleUserIds, $percentages)
            : [];
        $shares = $this->shares($method, $amountSen, $responsibleUserIds, $admin->id, $customAmounts, $percentages);
        $responsible = $this->responsibleFor($method, $shares, $responsibleUserIds, $percentages);

        return $this->withUploadedReceipt($receipt, function (?string $receiptPath) use ($house, $admin, $attributes, $shares, $percentages, $responsible, $responsibleUserIds, $customAmounts) {
            return DB::transaction(function () use ($house, $admin, $attributes, $shares, $percentages, $responsible, $receiptPath, $responsibleUserIds, $customAmounts) {
                $expense = $house->expenses()->create([
                    ...$attributes,
                    ...($receiptPath !== null ? ['receipt_path' => $receiptPath] : []),
                    'created_by' => $admin->id,
                ]);

                $this->syncParticipants($expense, $shares, $percentages, $responsible);

                if (($attributes['is_recurring'] ?? false) === true && ($attributes['recurrence_day_of_month'] ?? null) !== null) {
                    $series = $this->recurringSeries->createFromExpense(
                        $expense,
                        $responsibleUserIds,
                        $customAmounts,
                        $percentages,
                    );
                    $this->audit->recurringSeriesCreated($series, $admin);
                }

                $this->audit->expenseCreated($expense->fresh(), $admin);

                return $expense->fresh();
            });
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $responsibleUserIds
     * @param  array<int|string, string|null>  $customAmounts
     * @param  array<int|string, string|null>  $percentages
     */
    public function update(
        Expense $expense,
        House $house,
        User $admin,
        array $attributes,
        array $responsibleUserIds,
        array $customAmounts = [],
        array $percentages = [],
        ?UploadedFile $receipt = null,
    ): Expense {
        $this->assertActiveMembers($house, $responsibleUserIds);

        $amountSen = $attributes['amount_sen'];
        $method = SplitMethod::from($attributes['split_method']);
        $percentages = $method === SplitMethod::Percentage
            ? $this->assignedPercentages($responsibleUserIds, $percentages)
            : [];
        $shares = $this->shares($method, $amountSen, $responsibleUserIds, $admin->id, $customAmounts, $percentages);
        $responsible = $this->responsibleFor($method, $shares, $responsibleUserIds, $percentages);

        return $this->withUploadedReceipt($receipt, fn (?string $receiptPath) => DB::transaction(function () use ($expense, $admin, $attributes, $shares, $percentages, $responsible, $receiptPath) {
            // Lock the expense and its shares, then re-check: a housemate may
            // have submitted a payment since the policy check ran.
            $locked = $this->lockUnlockedExpense(
                $expense,
                'This expense cannot be edited because a payment has already been made.',
            );
            $previousAmountSen = $locked->amount_sen;
            $previousMethod = $locked->split_method;

            $this->assertSeriesMonthIsFree($locked, $attributes['year_month'] ?? $locked->year_month);

            if ($receiptPath !== null) {
                // The old file goes only once the new path is committed.
                $this->documents->deleteAfterCommit($locked->receipt_path);
                $attributes['receipt_path'] = $receiptPath;
            }

            $locked->update($attributes);
            $locked->participants()->delete();
            $this->syncParticipants($locked, $shares, $percentages, $responsible);

            $locked->refresh();
            $this->audit->expenseUpdated($locked, $admin, $previousAmountSen, $previousMethod);
            $expense->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        }));
    }

    /**
     * Who was actually chosen to pay, as opposed to the admin row that only
     * absorbs leftover sen. Recurring bills rebuild splits from this.
     *
     * @param  array<int, int>  $shares
     * @param  list<int>  $responsibleUserIds
     * @param  array<int, string>  $percentages
     * @return list<int>
     */
    private function responsibleFor(SplitMethod $method, array $shares, array $responsibleUserIds, array $percentages): array
    {
        return match ($method) {
            SplitMethod::Custom => array_map('intval', array_keys($shares)),
            SplitMethod::Percentage => array_map('intval', array_keys($percentages)),
            SplitMethod::Equal => array_map('intval', $responsibleUserIds),
        };
    }

    /**
     * A recurring series can hold only one bill per month.
     */
    private function assertSeriesMonthIsFree(Expense $expense, string $yearMonth): void
    {
        if ($yearMonth === $expense->year_month) {
            return;
        }

        if ($expense->recurring_series_id !== null) {
            $taken = Expense::withTrashed()
                ->whereKeyNot($expense->id)
                ->where('recurring_series_id', $expense->recurring_series_id)
                ->where('year_month', $yearMonth)
                ->exists();
        } else {
            $seriesId = $expense->recurring_source_id ?? $expense->id;

            $taken = Expense::withTrashed()
                ->whereKeyNot($expense->id)
                ->where('year_month', $yearMonth)
                ->where(fn ($query) => $query->where('recurring_source_id', $seriesId)->orWhere('id', $seriesId))
                ->exists();
        }

        if ($taken) {
            throw ValidationException::withMessages([
                'year_month' => 'This recurring bill already has an entry for that month.',
            ]);
        }
    }

    /**
     * Upload the receipt (if any), run the write, and delete the new file
     * again if the write throws, so failed saves leave no orphans.
     *
     * @template T
     *
     * @param  callable(?string): T  $write
     * @return T
     */
    private function withUploadedReceipt(?UploadedFile $receipt, callable $write): mixed
    {
        $receiptPath = $receipt !== null ? $this->documents->storeReceipt($receipt) : null;

        try {
            return $write($receiptPath);
        } catch (Throwable $exception) {
            $this->documents->delete($receiptPath);

            throw $exception;
        }
    }

    public function delete(Expense $expense): void
    {
        DB::transaction(function () use ($expense): void {
            $this->lockUnlockedExpense(
                $expense,
                'This expense cannot be deleted because a payment has already been made.',
            )->delete();
        });
    }

    public function markPaid(ExpenseParticipant $participant, User $user, ?UploadedFile $paymentProof = null): void
    {
        abort_unless($participant->user_id === $user->id, 403);
        abort_unless($user->activeMembership?->house_id === $participant->expense->house_id, 403);

        $this->assertStatus($participant, PaymentStatus::Unpaid, 'This share is not waiting to be marked as paid.');

        // Upload outside the transaction so the row lock is held briefly.
        $newProof = $paymentProof !== null ? $this->documents->storeProof($paymentProof) : null;

        try {
            DB::transaction(function () use ($participant, $user, $newProof): void {
                $locked = $this->lockParticipant($participant);
                $this->assertStatus($locked, PaymentStatus::Unpaid, 'This share is not waiting to be marked as paid.');

                $payload = [
                    'payment_status' => PaymentStatus::PendingVerification,
                    'paid_at' => now(),
                    'verified_by' => null,
                    'verified_at' => null,
                ];

                if ($newProof !== null) {
                    $this->documents->deleteAfterCommit($this->exclusivelyOwnedProof($locked));
                    $payload['payment_proof_path'] = $newProof;
                }

                $locked->update($payload);
                $this->audit->paymentPending($locked, $user);
                $participant->setRawAttributes($locked->getAttributes(), true);
            });
        } catch (Throwable $exception) {
            $this->documents->delete($newProof);

            throw $exception;
        }
    }

    public function confirm(ExpenseParticipant $participant, User $admin): void
    {
        DB::transaction(function () use ($participant, $admin): void {
            $locked = $this->lockParticipant($participant);
            $this->assertStatus($locked, PaymentStatus::PendingVerification, 'Only pending payments can be confirmed.');

            $locked->update([
                'payment_status' => PaymentStatus::Paid,
                'verified_by' => $admin->id,
                'verified_at' => now(),
            ]);
            $this->audit->paymentConfirmed($locked, $admin);
            $participant->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public function reject(ExpenseParticipant $participant, User $admin): void
    {
        DB::transaction(function () use ($participant, $admin): void {
            $locked = $this->lockParticipant($participant);
            $this->assertStatus($locked, PaymentStatus::PendingVerification, 'Only pending payments can be rejected.');

            $this->releaseAllocation($locked);

            // Only unlink the proof: a batch receipt is shared with other
            // shares and the payment row, so the file itself must stay.
            $locked->update([
                'payment_status' => PaymentStatus::Unpaid,
                'paid_at' => null,
                'verified_by' => null,
                'verified_at' => null,
                'payment_proof_path' => null,
            ]);
            $this->audit->paymentRejected($locked, $admin);
            $participant->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Detach a share from the batch payment it was submitted with.
     *
     * The parent payment's total is recalculated from what is left, and a
     * payment that no longer covers any share is removed. Receipt files are
     * never deleted here. Call inside a transaction.
     */
    public function releaseAllocation(ExpenseParticipant $participant): void
    {
        $allocation = PaymentAllocation::query()
            ->where('expense_participant_id', $participant->id)
            ->lockForUpdate()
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

        $payment->update(['amount_sen' => (int) $remaining->sum('allocated_amount_sen')]);
        $this->reconciler->assertBalanced($payment);
    }

    public function markInactivePaid(ExpenseParticipant $participant, User $admin, House $house): void
    {
        DB::transaction(function () use ($participant, $admin, $house): void {
            $locked = $this->lockParticipant($participant);
            $this->assertStatus(
                $locked,
                PaymentStatus::Unpaid,
                'Only unpaid inactive shares can be marked paid for record-keeping.',
            );

            $membership = $house->members()
                ->where('user_id', $locked->user_id)
                ->lockForUpdate()
                ->first();

            if ($membership === null || $membership->isActive()) {
                throw ValidationException::withMessages([
                    'payment' => 'This housemate is still active. They must mark the share as paid themselves.',
                ]);
            }

            $locked->update([
                'payment_status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'verified_by' => $admin->id,
                'verified_at' => now(),
            ]);
            $this->audit->shareWrittenOff($locked, $admin);
            $participant->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Re-read a share under a row lock. Callers must check its status on the
     * returned copy, never on the possibly stale model they were given.
     */
    private function lockParticipant(ExpenseParticipant $participant): ExpenseParticipant
    {
        $locked = ExpenseParticipant::query()->whereKey($participant->id)->lockForUpdate()->firstOrFail();
        $locked->setRelation('expense', $participant->expense);

        return $locked;
    }

    private function assertStatus(ExpenseParticipant $participant, PaymentStatus $expected, string $message): void
    {
        if ($participant->payment_status !== $expected) {
            throw ValidationException::withMessages(['payment' => $message]);
        }
    }

    /**
     * Lock an expense and all of its shares, and refuse if any share has
     * moved past unpaid. Call inside a transaction.
     */
    private function lockUnlockedExpense(Expense $expense, string $message): Expense
    {
        $locked = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
        $shares = $locked->participants()->lockForUpdate()->get();

        if ($shares->contains(fn (ExpenseParticipant $share) => $share->payment_status !== PaymentStatus::Unpaid)) {
            throw ValidationException::withMessages(['expense' => $message]);
        }

        return $locked;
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
     * @param  array<int|string, string|null>  $customAmounts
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
     * @param  list<int>  $responsibleUserIds
     */
    private function syncParticipants(Expense $expense, array $shares, array $percentages, array $responsibleUserIds): void
    {
        // Already filtered to non-empty values by assignedPercentages().
        $storedPercentages = [];

        foreach ($percentages as $userId => $percentage) {
            $storedPercentages[(int) $userId] = $percentage;
        }

        foreach ($shares as $userId => $amountSen) {
            ExpenseParticipant::query()->create([
                'expense_id' => $expense->id,
                'user_id' => $userId,
                'amount_sen' => $amountSen,
                'percentage' => $storedPercentages[$userId] ?? null,
                'remainder_only' => ! in_array((int) $userId, $responsibleUserIds, true),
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
