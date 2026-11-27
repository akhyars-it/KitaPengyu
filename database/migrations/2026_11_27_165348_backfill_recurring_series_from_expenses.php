<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Convert every existing recurring expense series into a RecurringSeries row.
 *
 * Series identity is COALESCE(recurring_source_id, id). Terms come from the
 * latest non-soft-deleted bill (falling back to the latest bill of any kind).
 * Soft-deleted monthly bills stay linked so skipped months remain skipped.
 *
 * Forward-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $bills = DB::table('expenses')
            ->where(function ($query): void {
                $query->where('is_recurring', true)
                    ->orWhereNotNull('recurring_source_id');
            })
            ->orderBy('id')
            ->get([
                'id',
                'house_id',
                'name',
                'description',
                'notes',
                'category',
                'amount_sen',
                'split_method',
                'recurrence_day_of_month',
                'is_recurring',
                'recurring_source_id',
                'created_by',
                'deleted_at',
                'updated_at',
                'created_at',
                'year_month',
            ]);

        if ($bills->isEmpty()) {
            return;
        }

        $grouped = $bills->groupBy(fn ($bill) => (string) ($bill->recurring_source_id ?? $bill->id));

        foreach ($grouped as $seriesBills) {
            $this->backfillOneSeries($seriesBills);
        }
    }

    public function down(): void
    {
        //
    }

    /**
     * @param  Collection<int, stdClass>  $seriesBills
     */
    private function backfillOneSeries(Collection $seriesBills): void
    {
        $alive = $seriesBills
            ->filter(fn ($bill) => $bill->deleted_at === null)
            ->sortBy([
                ['year_month', 'desc'],
                ['id', 'desc'],
            ])
            ->values();

        $template = $alive->first() ?? $seriesBills
            ->sortBy([
                ['year_month', 'desc'],
                ['id', 'desc'],
            ])
            ->first();

        if ($template === null) {
            return;
        }

        $day = $template->recurrence_day_of_month;
        $isActive = $template->deleted_at === null
            && (bool) $template->is_recurring
            && $day !== null;

        $status = $isActive ? 'active' : 'stopped';
        $stoppedAt = $isActive ? null : ($template->updated_at ?? $template->created_at);

        $seriesId = DB::table('recurring_series')->insertGetId([
            'house_id' => $template->house_id,
            'name' => $template->name,
            'description' => $template->description,
            'notes' => $template->notes,
            'category' => $template->category,
            'amount_sen' => $template->amount_sen,
            'split_method' => $template->split_method,
            'recurrence_day_of_month' => (int) ($day ?? 1),
            'status' => $status,
            'stopped_at' => $stoppedAt,
            'created_by' => $template->created_by,
            'created_at' => $template->created_at,
            'updated_at' => $template->updated_at,
        ]);

        if (in_array($template->split_method, ['percentage', 'custom'], true)) {
            $participants = DB::table('expense_participants')
                ->where('expense_id', $template->id)
                ->where('remainder_only', false)
                ->get(['user_id', 'amount_sen', 'percentage']);

            foreach ($participants as $participant) {
                DB::table('recurring_series_members')->insert([
                    'recurring_series_id' => $seriesId,
                    'user_id' => $participant->user_id,
                    'amount_sen' => $template->split_method === 'custom' ? $participant->amount_sen : null,
                    'percentage' => $template->split_method === 'percentage' ? $participant->percentage : null,
                    'created_at' => $template->created_at,
                    'updated_at' => $template->updated_at,
                ]);
            }
        }

        DB::table('expenses')
            ->whereIn('id', $seriesBills->pluck('id')->all())
            ->update(['recurring_series_id' => $seriesId]);
    }
};
