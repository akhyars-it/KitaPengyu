<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Http\Requests\Expense\MarkPaidRequest;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\Payment;
use App\Notifications\PaymentConfirmedNotification;
use App\Notifications\PaymentPendingNotification;
use App\Notifications\PaymentRejectedNotification;
use App\Services\AuditLogger;
use App\Services\ExpenseService;
use App\Services\PaymentReconciler;
use App\Support\DocumentStorage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(
        private DocumentStorage $documents,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        /** @var House $house */
        $house = $request->attributes->get('house');

        $shares = $request->user()
            ->expenseParticipations()
            ->whereHas('expense', fn ($query) => $query->where('house_id', $house->id))
            ->with('expense')
            ->latest()
            ->get();

        $history = $shares->map(fn (ExpenseParticipant $participant) => [
            'id' => $participant->id,
            'date' => ($participant->paid_at ?? $participant->created_at)?->format('d/m/Y'),
            'expense' => $participant->expense->name,
            'category' => $participant->expense->category,
            'month' => $participant->expense->year_month,
            'amount_sen' => $participant->amount_sen,
            'status' => $participant->payment_status->value,
            'payment_proof_url' => DocumentController::paymentProofUrl($participant),
            'payment_proof_format' => DocumentStorage::format($participant->payment_proof_path),
        ]);

        $unpaid = $shares
            ->filter(fn (ExpenseParticipant $participant) => $participant->payment_status === PaymentStatus::Unpaid)
            ->values()
            ->map(fn (ExpenseParticipant $participant) => [
                'id' => $participant->id,
                'expense' => $participant->expense->name,
                'category' => $participant->expense->category,
                'month' => $participant->expense->year_month,
                'amount_sen' => $participant->amount_sen,
            ]);

        return Inertia::render('Payments/Index', [
            'unpaid' => $unpaid,
            'history' => $history,
        ]);
    }

    public function store(Request $request, ExpenseService $expenses, PaymentReconciler $reconciler): RedirectResponse
    {
        $validated = $request->validate([
            'expense_participant_ids' => ['required', 'array', 'min:1'],
            // No exists: rule: payableShares() gives one answer for ids that
            // do not exist and ids that belong to someone else.
            'expense_participant_ids.*' => ['integer', 'distinct'],
            'receipt' => DocumentStorage::REQUIRED_RULES,
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var House|null $house */
        $house = $request->attributes->get('house');

        $shareIds = $validated['expense_participant_ids'];
        $this->payableShares($request, $house, $shareIds); // fail fast before uploading

        $receiptPath = $this->documents->storeBatchReceipt($request->file('receipt'));

        try {
            $shares = DB::transaction(function () use ($request, $house, $shareIds, $receiptPath, $validated, $expenses, $reconciler) {
                // Re-read under lock: a double submit or a parallel mark-paid
                // must see the first request's changes, not stale rows.
                $shares = $this->payableShares($request, $house, $shareIds, lock: true);

                foreach ($shares as $share) {
                    // An unpaid share cannot belong to a live payment. Clear any
                    // allocation left over from a rejection made before this fix.
                    $expenses->releaseAllocation($share);
                }

                $payment = Payment::query()->create([
                    'user_id' => $request->user()->id,
                    'house_id' => $house?->id,
                    'amount_sen' => (int) $shares->sum('amount_sen'),
                    'receipt_path' => $receiptPath,
                    'notes' => $validated['notes'] ?? null,
                    'paid_at' => now(),
                ]);

                foreach ($shares as $share) {
                    $payment->paymentAllocations()->create([
                        'expense_participant_id' => $share->id,
                        'allocated_amount_sen' => $share->amount_sen,
                    ]);

                    $share->update([
                        'payment_status' => PaymentStatus::PendingVerification,
                        'paid_at' => now(),
                        'payment_proof_path' => $receiptPath,
                        'verified_by' => null,
                        'verified_at' => null,
                    ]);

                    $this->audit->paymentPending($share, $request->user());
                }

                $reconciler->assertBalanced($payment);

                return $shares;
            });
        } catch (Throwable $exception) {
            $this->documents->delete($receiptPath);

            throw $exception;
        }

        foreach ($shares as $share) {
            $this->notifyHouseAdmin($share, new PaymentPendingNotification($share, $request->user()));
        }

        return back()->with('status', 'Payment submitted and waiting for admin confirmation.');
    }

    public function markPaid(MarkPaidRequest $request, ExpenseParticipant $participant, ExpenseService $expenses): RedirectResponse
    {
        $this->assertHouse($request, $participant);

        $expenses->markPaid(
            $participant,
            $request->user(),
            $request->hasFile('payment_proof') ? $request->file('payment_proof') : null,
        );

        $this->notifyHouseAdmin($participant, new PaymentPendingNotification($participant, $request->user()));

        return back()->with('status', 'Marked as paid. Waiting for admin confirmation.');
    }

    public function confirm(Request $request, ExpenseParticipant $participant, ExpenseService $expenses): RedirectResponse
    {
        $this->assertAdmin($request, $participant);
        $expenses->confirm($participant, $request->user());

        $this->notifyHousemate($participant, new PaymentConfirmedNotification($participant, $request->user()));

        return back()->with('status', 'Payment confirmed.');
    }

    public function reject(Request $request, ExpenseParticipant $participant, ExpenseService $expenses): RedirectResponse
    {
        $this->assertAdmin($request, $participant);
        $expenses->reject($participant, $request->user());

        $this->notifyHousemate($participant, new PaymentRejectedNotification($participant, $request->user()));

        return back()->with('status', 'Payment rejected.');
    }

    public function markInactivePaid(Request $request, ExpenseParticipant $participant, ExpenseService $expenses): RedirectResponse
    {
        $this->assertAdmin($request, $participant);
        $expenses->markInactivePaid($participant, $request->user(), $request->attributes->get('house'));

        return back()->with('status', 'Inactive share marked as paid.');
    }

    /**
     * The requested shares, provided every one is the caller's own unpaid
     * share in this house.
     *
     * @param  list<int>  $shareIds
     * @return Collection<int, ExpenseParticipant>
     */
    private function payableShares(Request $request, ?House $house, array $shareIds, bool $lock = false): Collection
    {
        $shares = ExpenseParticipant::query()
            ->whereIn('id', $shareIds)
            ->where('user_id', $request->user()->id)
            ->where('payment_status', PaymentStatus::Unpaid)
            ->when(
                $house !== null,
                fn ($query) => $query->whereHas('expense', fn ($expense) => $expense->where('house_id', $house->id)),
            )
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('id')
            ->get();

        if ($shares->count() !== count($shareIds)) {
            throw ValidationException::withMessages([
                'expense_participant_ids' => 'One or more selected expenses cannot be paid.',
            ]);
        }

        return $shares;
    }

    private function notifyHouseAdmin(ExpenseParticipant $participant, PaymentPendingNotification $notification): void
    {
        $participant->loadMissing('expense.house');
        $admin = $participant->expense->house->activeAdmin()?->user;

        $admin?->notify($notification);
    }

    private function notifyHousemate(ExpenseParticipant $participant, PaymentConfirmedNotification|PaymentRejectedNotification $notification): void
    {
        $participant->loadMissing('user');
        $participant->user?->notify($notification);
    }

    private function assertHouse(Request $request, ExpenseParticipant $participant): void
    {
        $participant->loadMissing('expense');
        abort_unless($participant->expense->house_id === $request->attributes->get('house')->id, 404);
    }

    private function assertAdmin(Request $request, ExpenseParticipant $participant): void
    {
        $this->assertHouse($request, $participant);
        abort_unless($request->attributes->get('membership')->isAdmin(), 403);
    }
}
