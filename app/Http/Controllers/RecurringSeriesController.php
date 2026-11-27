<?php

namespace App\Http\Controllers;

use App\Enums\RecurringSeriesStatus;
use App\Http\Requests\RecurringSeries\StoreRecurringSeriesRequest;
use App\Http\Requests\RecurringSeries\UpdateRecurringSeriesRequest;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\RecurringSeries;
use App\Services\RecurringExpenseGenerator;
use App\Services\RecurringSeriesService;
use App\Support\ExpenseCategories;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class RecurringSeriesController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', RecurringSeries::class);

        /** @var House $house */
        $house = $request->attributes->get('house');
        /** @var HouseMember $membership */
        $membership = $request->attributes->get('membership');
        $isAdmin = $membership->isAdmin();

        $series = $house->recurringSeries()
            ->with(['members.user'])
            ->when(
                ! $isAdmin,
                fn ($query) => $query->where('status', RecurringSeriesStatus::Active),
            )
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")
            ->orderBy('name')
            ->get()
            ->map(fn (RecurringSeries $item) => $this->seriesPayload($item));

        return Inertia::render('Recurring/Index', [
            'series' => $series,
            'is_admin' => $isAdmin,
            'categories' => ExpenseCategories::GROUPS,
            'members' => $isAdmin
                ? $house->activeMembers()->with('user')->get()->map(fn (HouseMember $member) => [
                    'id' => $member->user_id,
                    'name' => $member->user->name,
                ])->values()
                : [],
        ]);
    }

    public function store(StoreRecurringSeriesRequest $request, RecurringSeriesService $service): RedirectResponse
    {
        /** @var House $house */
        $house = $request->attributes->get('house');

        $service->create(
            $house,
            $request->user(),
            $this->seriesAttributes($request),
            array_map('intval', $request->input('responsible_user_ids', [])),
            $request->input('custom_amounts', []),
            $request->input('percentages', []),
            $request->boolean('generate_current_month'),
        );

        return redirect()->route('recurring.index')
            ->with('status', 'Recurring bill created.');
    }

    public function update(
        UpdateRecurringSeriesRequest $request,
        RecurringSeries $recurringSeries,
        RecurringSeriesService $service,
    ): RedirectResponse {
        /** @var House $house */
        $house = $request->attributes->get('house');
        abort_unless($recurringSeries->house_id === $house->id, 404);

        $service->update(
            $recurringSeries,
            $house,
            $request->user(),
            $this->seriesAttributes($request),
            array_map('intval', $request->input('responsible_user_ids', [])),
            $request->input('custom_amounts', []),
            $request->input('percentages', []),
        );

        return redirect()->route('recurring.index')
            ->with('status', 'Recurring bill updated.');
    }

    public function pause(Request $request, RecurringSeries $recurringSeries, RecurringSeriesService $service): RedirectResponse
    {
        abort_unless($recurringSeries->house_id === $request->attributes->get('house')->id, 404);
        $this->authorize('pause', $recurringSeries);

        $service->pause($recurringSeries, $request->user());

        return redirect()->route('recurring.index')->with('status', 'Recurring bill paused.');
    }

    public function resume(Request $request, RecurringSeries $recurringSeries, RecurringSeriesService $service): RedirectResponse
    {
        abort_unless($recurringSeries->house_id === $request->attributes->get('house')->id, 404);
        $this->authorize('resume', $recurringSeries);

        $service->resume($recurringSeries, $request->user());

        return redirect()->route('recurring.index')->with('status', 'Recurring bill resumed.');
    }

    public function stop(Request $request, RecurringSeries $recurringSeries, RecurringSeriesService $service): RedirectResponse
    {
        abort_unless($recurringSeries->house_id === $request->attributes->get('house')->id, 404);
        $this->authorize('stop', $recurringSeries);

        $service->stop($recurringSeries, $request->user());

        return redirect()->route('recurring.index')->with('status', 'Recurring bill stopped.');
    }

    /**
     * @return array<string, mixed>
     */
    private function seriesAttributes(StoreRecurringSeriesRequest $request): array
    {
        return [
            'name' => $request->string('name')->toString(),
            'category' => $request->string('category')->toString(),
            'amount_sen' => Money::toSen($request->string('amount')->toString()),
            'description' => $request->input('description'),
            'notes' => $request->input('notes'),
            'split_method' => $request->string('split_method')->toString(),
            'recurrence_day_of_month' => $request->integer('recurrence_day_of_month'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function seriesPayload(RecurringSeries $series): array
    {
        $now = Carbon::now(RecurringExpenseGenerator::TIMEZONE);
        $nextMonth = $this->nextBillMonth($series, $now);
        $dueDay = min($series->recurrence_day_of_month, Carbon::createFromFormat('Y-m', $nextMonth, RecurringExpenseGenerator::TIMEZONE)->daysInMonth);

        return [
            'id' => $series->id,
            'name' => $series->name,
            'description' => $series->description,
            'notes' => $series->notes,
            'category' => $series->category,
            'amount_sen' => $series->amount_sen,
            'amount' => Money::fromSen($series->amount_sen),
            'split_method' => $series->split_method->value,
            'recurrence_day_of_month' => $series->recurrence_day_of_month,
            'status' => $series->status->value,
            'stopped_at' => $series->stopped_at?->toIso8601String(),
            'next_bill_month' => $nextMonth,
            'next_due_day' => $dueDay,
            'responsible_user_ids' => $series->members->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all(),
            'custom_amounts' => $series->members
                ->filter(fn ($member) => $member->amount_sen !== null)
                ->mapWithKeys(fn ($member) => [$member->user_id => Money::fromSen((int) $member->amount_sen)])
                ->all(),
            'percentages' => $series->members
                ->filter(fn ($member) => $member->percentage !== null)
                ->mapWithKeys(fn ($member) => [$member->user_id => (string) $member->percentage])
                ->all(),
            'members' => $series->members->map(fn ($member) => [
                'user_id' => $member->user_id,
                'name' => $member->user->name,
                'amount_sen' => $member->amount_sen,
                'percentage' => $member->percentage !== null ? (string) $member->percentage : null,
            ])->values(),
        ];
    }

    private function nextBillMonth(RecurringSeries $series, Carbon $asOf): string
    {
        $current = $asOf->format('Y-m');
        $dueDay = min($series->recurrence_day_of_month, $asOf->daysInMonth);

        if ($asOf->day < $dueDay) {
            return $current;
        }

        return $asOf->copy()->startOfMonth()->addMonth()->format('Y-m');
    }
}
