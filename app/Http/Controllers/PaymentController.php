<?php

namespace App\Http\Controllers;

use App\Http\Requests\Expense\MarkPaidRequest;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Notifications\PaymentConfirmedNotification;
use App\Notifications\PaymentPendingNotification;
use App\Notifications\PaymentRejectedNotification;
use App\Services\ExpenseService;
use App\Support\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(private DocumentStorage $documents) {}

    public function index(Request $request): Response
    {
        /** @var House $house */
        $house = $request->attributes->get('house');

        $history = $request->user()
            ->expenseParticipations()
            ->whereHas('expense', fn ($query) => $query->where('house_id', $house->id))
            ->with('expense')
            ->latest()
            ->get()
            ->map(fn (ExpenseParticipant $participant) => [
                'id' => $participant->id,
                'date' => ($participant->paid_at ?? $participant->created_at)?->format('d/m/Y'),
                'expense' => $participant->expense->name,
                'month' => $participant->expense->year_month,
                'amount_sen' => $participant->amount_sen,
                'status' => $participant->payment_status->value,
                'payment_proof_path' => $participant->payment_proof_path,
                'payment_proof_url' => $this->documents->temporaryUrl($participant->payment_proof_path),
            ]);

        return Inertia::render('Payments/Index', [
            'history' => $history,
        ]);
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
