<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use App\Http\Requests\Expense\StoreExpenseRequest;
use App\Http\Requests\Expense\UpdateExpenseRequest;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\House;
use App\Services\ExpenseService;
use App\Support\DocumentStorage;
use App\Support\ExpenseCategories;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function __construct(private DocumentStorage $documents) {}

    public function index(Request $request): RedirectResponse
    {
        $month = $request->string('month')->toString();

        return redirect()->route('dashboard', array_filter([
            'month' => $month !== '' ? $month : null,
        ]));
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Expense::class);

        return Inertia::render('Expenses/Form', [
            'expense' => null,
            'categories' => ExpenseCategories::GROUPS,
            'default_month' => Carbon::now('Asia/Kuala_Lumpur')->format('Y-m'),
            'members' => $this->activeMemberOptions($request->attributes->get('house')),
        ]);
    }

    public function store(StoreExpenseRequest $request, ExpenseService $expenses): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');

        $expenses->create(
            $house,
            $request->user(),
            $this->expenseAttributes($request),
            array_map('intval', $request->input('responsible_user_ids', [])),
            $request->input('custom_amounts', []),
            $request->input('percentages', []),
        );

        return redirect()->route('dashboard', ['month' => $request->string('year_month')])
            ->with('status', 'Expense added.');
    }

    public function show(Request $request, Expense $expense): Response
    {
        $this->authorize('view', $expense);

        /** @var House $house */
        $house = $request->attributes->get('house');
        abort_unless($expense->house_id === $house->id, 404);

        $expense->load(['participants.user']);
        $membersByUserId = $house->members()->with('user')->get()->keyBy('user_id');
        $membership = $request->attributes->get('membership');

        return Inertia::render('Expenses/Show', [
            'expense' => [
                'id' => $expense->id,
                'name' => $expense->name,
                'category' => $expense->category,
                'amount_sen' => $expense->amount_sen,
                'year_month' => $expense->year_month,
                'description' => $expense->description,
                'due_date' => $expense->due_date?->toDateString(),
                'notes' => $expense->notes,
                'split_method' => $expense->split_method->value,
                'locked' => $expense->participants->contains(
                    fn ($participant) => $participant->payment_status !== PaymentStatus::Unpaid
                ),
                'payment_instructions' => $house->payment_instructions,
                'receipt_path' => $expense->receipt_path,
                'receipt_url' => $this->documents->temporaryUrl($expense->receipt_path),
                'audit_logs' => $this->auditLogPayload($expense),
                'participants' => $expense->participants->map(function ($participant) use ($request, $membership, $membersByUserId) {
                    $member = $membersByUserId->get($participant->user_id);

                    return [
                        'id' => $participant->id,
                        'user_id' => $participant->user_id,
                        'name' => $participant->user->name,
                        'inactive' => $member === null || ! $member->isActive(),
                        'amount_sen' => $participant->amount_sen,
                        'status' => $participant->payment_status->value,
                        'is_mine' => $participant->user_id === $request->user()->id,
                        'can_mark_paid' => $participant->user_id === $request->user()->id
                            && $participant->payment_status === PaymentStatus::Unpaid,
                        'can_confirm_or_reject' => $membership->isAdmin()
                            && $participant->payment_status === PaymentStatus::PendingVerification,
                        'can_mark_inactive_paid' => $membership->isAdmin()
                            && ($member === null || ! $member->isActive())
                            && $participant->payment_status === PaymentStatus::Unpaid,
                        'payment_proof_path' => $participant->payment_proof_path,
                        'payment_proof_url' => $this->documents->temporaryUrl($participant->payment_proof_path),
                    ];
                })->values(),
            ],
        ]);
    }

    public function edit(Request $request, Expense $expense): Response
    {
        $this->authorize('update', $expense);

        $expense->load('participants');

        return Inertia::render('Expenses/Form', [
            'expense' => [
                'id' => $expense->id,
                'name' => $expense->name,
                'category' => $expense->category,
                'amount' => Money::fromSen($expense->amount_sen),
                'year_month' => $expense->year_month,
                'description' => $expense->description,
                'due_date' => $expense->due_date?->toDateString(),
                'notes' => $expense->notes,
                'split_method' => $expense->split_method->value,
                'responsible_user_ids' => $this->responsibleUserIdsForEdit($expense),
                'custom_amounts' => $expense->participants
                    ->mapWithKeys(fn ($participant) => [$participant->user_id => Money::fromSen($participant->amount_sen)])
                    ->all(),
                'percentages' => $expense->participants
                    ->filter(fn ($participant) => $participant->percentage !== null)
                    ->mapWithKeys(fn ($participant) => [$participant->user_id => (string) $participant->percentage])
                    ->all(),
                'receipt_path' => $expense->receipt_path,
                'receipt_url' => $this->documents->temporaryUrl($expense->receipt_path),
                'audit_logs' => $this->auditLogPayload($expense),
                'is_recurring' => $expense->is_recurring,
                'recurrence_day_of_month' => $expense->recurrence_day_of_month,
            ],
            'categories' => ExpenseCategories::GROUPS,
            'default_month' => $expense->year_month,
            'members' => $this->activeMemberOptions($request->attributes->get('house')),
        ]);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense, ExpenseService $expenses): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');
        abort_unless($expense->house_id === $house->id, 404);

        $expenses->update(
            $expense,
            $house,
            $request->user(),
            $this->expenseAttributes($request),
            array_map('intval', $request->input('responsible_user_ids', [])),
            $request->input('custom_amounts', []),
            $request->input('percentages', []),
        );

        return redirect()->route('expenses.show', $expense)->with('status', 'Expense updated.');
    }

    public function destroy(Request $request, Expense $expense, ExpenseService $expenses): RedirectResponse
    {
        $this->authorize('delete', $expense);
        abort_unless($expense->house_id === $request->attributes->get('house')->id, 404);

        $expenses->delete($expense);

        return redirect()->route('dashboard', ['month' => $expense->year_month])
            ->with('status', 'Expense deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function expenseAttributes(StoreExpenseRequest $request): array
    {
        $attributes = [
            'name' => $request->string('name')->toString(),
            'category' => $request->string('category')->toString(),
            'amount_sen' => Money::toSen($request->string('amount')->toString()),
            'year_month' => $request->string('year_month')->toString(),
            'description' => $request->input('description'),
            'due_date' => $request->input('due_date'),
            'notes' => $request->input('notes'),
            'split_method' => $request->string('split_method')->toString(),
            'is_recurring' => $request->boolean('is_recurring'),
            'recurrence_day_of_month' => $request->boolean('is_recurring')
                ? $request->integer('recurrence_day_of_month')
                : null,
        ];

        if ($request->hasFile('receipt')) {
            $existing = $request->route('expense');
            $attributes['receipt_path'] = $this->documents->storeReceipt(
                $request->file('receipt'),
                $existing instanceof Expense ? $existing->receipt_path : null,
            );
        }

        return $attributes;
    }

    /**
     * @return list<array{id: int, action: string, description: string, user_name: string, created_at: string|null}>
     */
    private function auditLogPayload(Expense $expense): array
    {
        return $expense->auditLogs()
            ->with('user')
            ->latest()
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'user_name' => $log->user->name,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Remainder-only Admin rows have a null percentage and should not be
     * treated as originally responsible on the edit form.
     *
     * @return list<int>
     */
    private function responsibleUserIdsForEdit(Expense $expense): array
    {
        if ($expense->split_method !== SplitMethod::Percentage) {
            return $expense->participants->pluck('user_id')->all();
        }

        return $expense->participants
            ->filter(fn ($participant) => $participant->percentage !== null)
            ->pluck('user_id')
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function activeMemberOptions(House $house): array
    {
        return $house->activeMembers()
            ->with('user')
            ->get()
            ->map(fn ($member) => [
                'id' => $member->user_id,
                'name' => $member->user->name,
            ])
            ->values()
            ->all();
    }
}
