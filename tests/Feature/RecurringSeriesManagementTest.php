<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\RecurringSeriesStatus;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\RecurringSeries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\Concerns\CreatesRecurringSeries;
use Tests\TestCase;
use Tighten\Ziggy\BladeRouteGenerator;

class RecurringSeriesManagementTest extends TestCase
{
    use CreatesHouses, CreatesRecurringSeries, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        BladeRouteGenerator::$generated = false;
    }

    public function test_housemate_sees_only_active_series_and_cannot_mutate(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $active = $this->recurringBill($house, $admin, day: 1, members: [$admin, $ali]);
        $paused = $this->recurringBill(
            $house,
            $admin,
            day: 2,
            members: [$admin],
            name: 'Paused Bill',
            status: RecurringSeriesStatus::Paused,
        );
        $stopped = $this->recurringBill(
            $house,
            $admin,
            day: 3,
            members: [$admin],
            name: 'Stopped Bill',
            status: RecurringSeriesStatus::Stopped,
        );

        $this->actingAs($ali)
            ->get(route('recurring.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Recurring/Index')
                ->where('is_admin', false)
                ->has('series', 1)
                ->where('series.0.id', $active->recurring_series_id)
            );

        $this->actingAs($ali)
            ->post(route('recurring.store'), $this->validPayload([$admin->id, $ali->id]))
            ->assertForbidden();

        $this->actingAs($ali)
            ->patch(route('recurring.update', $active->recurring_series_id), $this->validPayload([$admin->id, $ali->id]))
            ->assertForbidden();

        $this->actingAs($ali)->post(route('recurring.pause', $active->recurring_series_id))->assertForbidden();
        $this->actingAs($ali)->post(route('recurring.resume', $paused->recurring_series_id))->assertForbidden();
        $this->actingAs($ali)->post(route('recurring.stop', $active->recurring_series_id))->assertForbidden();
        $this->actingAs($ali)->post(route('recurring.stop', $stopped->recurring_series_id))->assertForbidden();
    }

    public function test_cross_house_series_returns_404(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        [$otherAdmin] = $this->createHouseWithAdmin();
        $series = $this->recurringBill($house, $admin, day: 1, members: [$admin]);

        $this->actingAs($otherAdmin)
            ->patch(route('recurring.update', $series->recurring_series_id), $this->validPayload([$otherAdmin->id]))
            ->assertNotFound();

        $this->actingAs($otherAdmin)
            ->post(route('recurring.pause', $series->recurring_series_id))
            ->assertNotFound();
    }

    public function test_admin_can_create_with_and_without_generating_current_month(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->travelTo(now('Asia/Kuala_Lumpur')->setDate(2026, 11, 10)->startOfDay());

        $this->actingAs($admin)
            ->post(route('recurring.store'), [
                ...$this->validPayload([$admin->id, $ali->id]),
                'generate_current_month' => false,
            ])
            ->assertRedirect(route('recurring.index'));

        $series = RecurringSeries::query()->sole();
        $this->assertSame(0, Expense::query()->where('recurring_series_id', $series->id)->count());
        $this->assertSame('recurring_series_created', AuditLog::query()->where('action', 'recurring_series_created')->sole()->action);

        $this->actingAs($admin)
            ->post(route('recurring.store'), [
                ...$this->validPayload([$admin->id, $ali->id], name: 'Power'),
                'generate_current_month' => true,
            ])
            ->assertRedirect(route('recurring.index'));

        $power = RecurringSeries::query()->where('name', 'Power')->sole();
        $bill = Expense::query()->where('recurring_series_id', $power->id)->sole();
        $this->assertSame(now('Asia/Kuala_Lumpur')->format('Y-m'), $bill->year_month);
    }

    public function test_admin_edit_changes_future_terms_without_touching_existing_bills(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bill = $this->recurringBill($house, $admin, day: 1, members: [$admin, $ali], amountSen: 10000);

        ExpenseParticipant::query()->where('expense_id', $bill->id)->update([
            'payment_status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('recurring.update', $bill->recurring_series_id), [
                'name' => 'New Name',
                'category' => 'WiFi / Internet',
                'amount' => '250.00',
                'split_method' => 'equal',
                'recurrence_day_of_month' => 15,
                'responsible_user_ids' => [$admin->id, $ali->id],
            ])
            ->assertRedirect(route('recurring.index'));

        $series = RecurringSeries::query()->findOrFail($bill->recurring_series_id);
        $this->assertSame('New Name', $series->name);
        $this->assertSame(25000, $series->amount_sen);
        $this->assertSame(15, $series->recurrence_day_of_month);

        $this->assertSame('WiFi', $bill->fresh()->name);
        $this->assertSame(10000, $bill->fresh()->amount_sen);
        $this->assertSame(
            'recurring_series_updated',
            AuditLog::query()->where('action', 'recurring_series_updated')->sole()->action,
        );
    }

    public function test_stopped_series_rejects_edit_pause_and_resume(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $bill = $this->recurringBill(
            $house,
            $admin,
            day: 1,
            members: [$admin],
            status: RecurringSeriesStatus::Stopped,
        );

        $this->actingAs($admin)
            ->patch(route('recurring.update', $bill->recurring_series_id), $this->validPayload([$admin->id]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('recurring.pause', $bill->recurring_series_id))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('recurring.resume', $bill->recurring_series_id))
            ->assertForbidden();
    }

    public function test_pause_resume_and_stop_write_audit_entries(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $bill = $this->recurringBill($house, $admin, day: 1, members: [$admin]);

        $this->actingAs($admin)->post(route('recurring.pause', $bill->recurring_series_id))->assertRedirect();
        $this->actingAs($admin)->post(route('recurring.resume', $bill->recurring_series_id))->assertRedirect();
        $this->actingAs($admin)->post(route('recurring.stop', $bill->recurring_series_id))->assertRedirect();

        $actions = AuditLog::query()->orderBy('id')->pluck('action')->all();
        $this->assertContains('recurring_series_paused', $actions);
        $this->assertContains('recurring_series_resumed', $actions);
        $this->assertContains('recurring_series_stopped', $actions);
        $this->assertTrue(RecurringSeries::query()->find($bill->recurring_series_id)->isStopped());
    }

    public function test_guests_do_not_receive_recurring_routes_in_ziggy(): void
    {
        $content = $this->get('/login')->assertOk()->getContent();
        preg_match('/const Ziggy=(\{.*?\});/s', $content, $match);
        $this->assertNotEmpty($match);
        $routes = array_keys(json_decode($match[1], true)['routes'] ?? []);

        foreach (['recurring.index', 'recurring.store', 'recurring.update', 'recurring.pause', 'recurring.resume', 'recurring.stop'] as $name) {
            $this->assertNotContains($name, $routes);
        }
    }

    /**
     * @param  list<int>  $responsible
     * @return array<string, mixed>
     */
    private function validPayload(array $responsible, string $name = 'WiFi'): array
    {
        return [
            'name' => $name,
            'category' => 'WiFi / Internet',
            'amount' => '100.00',
            'description' => null,
            'notes' => null,
            'split_method' => 'equal',
            'recurrence_day_of_month' => 1,
            'responsible_user_ids' => $responsible,
        ];
    }
}
