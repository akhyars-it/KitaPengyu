<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\HouseMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class ExpensePaymentTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_equal_split_assigns_remainder_to_admin(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $siti = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'Household Items',
                'category' => 'Household Items',
                'amount' => '100.00',
                'year_month' => '2026-09',
                'split_method' => 'equal',
                'responsible_user_ids' => [$ali->id, $siti->id, $admin->id],
            ])
            ->assertRedirect();

        $expense = Expense::query()->first();
        $shares = $expense->participants()->pluck('amount_sen', 'user_id');

        $this->assertSame(3334, $shares[$admin->id]);
        $this->assertSame(3333, $shares[$ali->id]);
        $this->assertSame(3333, $shares[$siti->id]);
        $this->assertSame(10000, $shares->sum());
    }

    public function test_equal_split_adds_admin_for_leftover_when_not_selected(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $siti = $this->addHousemate($house);
        $farah = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'Household Items',
                'category' => 'Household Items',
                'amount' => '100.00',
                'year_month' => '2026-09',
                'split_method' => 'equal',
                'responsible_user_ids' => [$ali->id, $siti->id, $farah->id],
            ])
            ->assertRedirect();

        $shares = Expense::query()->first()->participants()->pluck('amount_sen', 'user_id');

        $this->assertSame(1, $shares[$admin->id]);
        $this->assertSame(3333, $shares[$ali->id]);
        $this->assertSame(10000, $shares->sum());
    }

    public function test_percentage_split_floors_shares_and_persists_percentages(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $siti = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'WiFi',
                'category' => 'WiFi / Internet',
                'amount' => '100.00',
                'year_month' => '2026-09',
                'split_method' => 'percentage',
                'responsible_user_ids' => [$admin->id, $ali->id, $siti->id],
                'percentages' => [
                    $admin->id => '40.5',
                    $ali->id => '30',
                    $siti->id => '29.5',
                ],
            ])
            ->assertRedirect();

        $expense = Expense::query()->first();
        $participants = $expense->participants()->get()->keyBy('user_id');

        $this->assertSame(4050, $participants[$admin->id]->amount_sen);
        $this->assertSame(3000, $participants[$ali->id]->amount_sen);
        $this->assertSame(2950, $participants[$siti->id]->amount_sen);
        $this->assertEquals(40.5, (float) $participants[$admin->id]->percentage);
        $this->assertEquals(30, (float) $participants[$ali->id]->percentage);
        $this->assertEquals(29.5, (float) $participants[$siti->id]->percentage);
        $this->assertSame(10000, $participants->sum('amount_sen'));
    }

    public function test_percentage_split_adds_admin_remainder_only_row_when_not_selected(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $siti = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'Electricity',
                'category' => 'Electricity',
                'amount' => '100.01',
                'year_month' => '2026-09',
                'split_method' => 'percentage',
                'responsible_user_ids' => [$ali->id, $siti->id],
                'percentages' => [
                    $ali->id => '50',
                    $siti->id => '50',
                ],
            ])
            ->assertRedirect();

        $expense = Expense::query()->first();
        $participants = $expense->participants()->get()->keyBy('user_id');

        $this->assertSame(5000, $participants[$ali->id]->amount_sen);
        $this->assertSame(5000, $participants[$siti->id]->amount_sen);
        $this->assertSame(1, $participants[$admin->id]->amount_sen);
        $this->assertNull($participants[$admin->id]->percentage);
        $this->assertEquals(50, (float) $participants[$ali->id]->percentage);
        $this->assertSame(10001, $participants->sum('amount_sen'));

        $this->actingAs($admin)
            ->get(route('expenses.edit', $expense))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Expenses/Form')
                ->where('expense.split_method', 'percentage')
                ->where('expense.responsible_user_ids', [$ali->id, $siti->id])
                ->where("expense.percentages.{$ali->id}", '50.00')
                ->where("expense.percentages.{$siti->id}", '50.00')
                ->missing("expense.percentages.{$admin->id}"));
    }

    public function test_percentage_split_adds_leftover_sen_to_admin_when_they_are_on_the_bill(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'Water',
                'category' => 'Water',
                'amount' => '100.01',
                'year_month' => '2026-09',
                'split_method' => 'percentage',
                'responsible_user_ids' => [$admin->id, $ali->id],
                'percentages' => [
                    $admin->id => '50',
                    $ali->id => '50',
                ],
            ])
            ->assertRedirect();

        $participants = Expense::query()->first()->participants()->get()->keyBy('user_id');

        $this->assertSame(5001, $participants[$admin->id]->amount_sen);
        $this->assertSame(5000, $participants[$ali->id]->amount_sen);
        $this->assertEquals(50, (float) $participants[$admin->id]->percentage);
        $this->assertSame(10001, $participants->sum('amount_sen'));
    }

    public function test_percentage_split_is_rejected_when_percentages_do_not_sum_to_100(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'WiFi',
                'category' => 'WiFi / Internet',
                'amount' => '100.00',
                'year_month' => '2026-09',
                'split_method' => 'percentage',
                'responsible_user_ids' => [$admin->id, $ali->id],
                'percentages' => [
                    $admin->id => '90',
                    $ali->id => '9',
                ],
            ])
            ->assertSessionHasErrors('percentages');
    }

    public function test_custom_split_cannot_bill_a_user_outside_the_house(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $outsider = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('expenses.store'), $this->customSplitPayload([$ali->id], [
                $ali->id => '10.00',
                $outsider->id => '90.00',
            ]))
            ->assertSessionHasErrors('custom_amounts');

        $this->assertSame(0, Expense::query()->count());
        $this->assertSame(0, ExpenseParticipant::query()->where('user_id', $outsider->id)->count());
    }

    public function test_custom_split_cannot_bill_a_housemate_who_is_not_selected(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), $this->customSplitPayload([$ali->id], [
                $ali->id => '60.00',
                $bala->id => '40.00',
            ]))
            ->assertSessionHasErrors('custom_amounts');

        $this->assertSame(0, Expense::query()->count());
    }

    public function test_custom_split_cannot_bill_an_outsider_on_update(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $outsider = User::factory()->create();
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'amount_sen' => 10000]);
        ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $ali->id, 'amount_sen' => 10000]);

        $this->actingAs($admin)
            ->put(route('expenses.update', $expense), $this->customSplitPayload([$ali->id], [
                $ali->id => '10.00',
                $outsider->id => '90.00',
            ]))
            ->assertSessionHasErrors('custom_amounts');

        $this->assertSame(0, ExpenseParticipant::query()->where('user_id', $outsider->id)->count());
    }

    public function test_custom_split_amounts_must_be_valid_ringgit(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        foreach (['-10.00', '10.123', 'abc', '1e3'] as $bad) {
            $this->actingAs($admin)
                ->post(route('expenses.store'), $this->customSplitPayload([$admin->id, $ali->id], [
                    $admin->id => '90.00',
                    $ali->id => $bad,
                ]))
                ->assertSessionHasErrors("custom_amounts.{$ali->id}");
        }

        $this->assertSame(0, Expense::query()->count());
    }

    /**
     * @param  list<int>  $responsible
     * @param  array<int, string>  $amounts
     * @return array<string, mixed>
     */
    private function customSplitPayload(array $responsible, array $amounts): array
    {
        return [
            'name' => 'Repairs',
            'category' => 'Repairs',
            'amount' => '100.00',
            'year_month' => '2026-09',
            'split_method' => 'custom',
            'responsible_user_ids' => $responsible,
            'custom_amounts' => $amounts,
        ];
    }

    public function test_custom_split_is_rejected_when_amounts_do_not_match(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'WiFi',
                'category' => 'WiFi / Internet',
                'amount' => '100.00',
                'year_month' => '2026-09',
                'split_method' => 'custom',
                'responsible_user_ids' => [$admin->id, $ali->id],
                'custom_amounts' => [
                    $admin->id => '40.00',
                    $ali->id => '50.00',
                ],
            ])
            ->assertSessionHasErrors('participants');
    }

    public function test_expense_cannot_be_edited_after_a_payment_is_marked(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Water',
            'category' => 'Water',
            'amount' => '10.00',
            'year_month' => '2026-09',
            'split_method' => 'equal',
            'responsible_user_ids' => [$admin->id, $ali->id],
        ]);

        $participant = ExpenseParticipant::query()->where('user_id', $ali->id)->first();

        $this->actingAs($ali)
            ->post(route('payments.mark-paid', $participant))
            ->assertRedirect();

        $this->assertSame(
            PaymentStatus::PendingVerification,
            $participant->fresh()->payment_status,
        );

        $expense = Expense::query()->first();

        $this->actingAs($admin)
            ->put(route('expenses.update', $expense), [
                'name' => 'Water edited',
                'category' => 'Water',
                'amount' => '12.00',
                'year_month' => '2026-09',
                'split_method' => 'equal',
                'responsible_user_ids' => [$admin->id, $ali->id],
            ])
            ->assertForbidden();
    }

    public function test_admin_can_confirm_or_reject_pending_payments(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Gas',
            'category' => 'Gas',
            'amount' => '20.00',
            'year_month' => '2026-09',
            'split_method' => 'equal',
            'responsible_user_ids' => [$ali->id],
        ]);

        $participant = ExpenseParticipant::query()->where('user_id', $ali->id)->first();

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $this->actingAs($admin)
            ->post(route('payments.reject', $participant))
            ->assertRedirect();

        $this->assertSame(PaymentStatus::Unpaid, $participant->fresh()->payment_status);

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $this->actingAs($admin)
            ->post(route('payments.confirm', $participant))
            ->assertRedirect();

        $this->assertSame(PaymentStatus::Paid, $participant->fresh()->payment_status);
    }

    public function test_new_members_are_not_added_to_existing_expenses(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Rent',
            'category' => 'House Rent',
            'amount' => '2300.00',
            'year_month' => '2026-09',
            'split_method' => 'equal',
            'responsible_user_ids' => [$admin->id, $ali->id],
        ]);

        $newMember = $this->addHousemate($house);
        $expense = Expense::query()->first();

        $this->assertFalse($expense->participants()->where('user_id', $newMember->id)->exists());
        $this->assertSame(2, $expense->participants()->count());
    }

    public function test_leaving_keeps_participant_rows_and_allows_admin_to_mark_inactive_paid(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Cleaning',
            'category' => 'Cleaning',
            'amount' => '50.00',
            'year_month' => '2026-09',
            'split_method' => 'equal',
            'responsible_user_ids' => [$admin->id, $ali->id],
        ]);

        $this->actingAs($ali)
            ->post(route('house.leave'))
            ->assertRedirect(route('onboarding'));

        $participant = ExpenseParticipant::query()->where('user_id', $ali->id)->first();

        $this->assertNotNull($participant);
        $this->assertSame(MemberStatus::Left, HouseMember::query()->where('user_id', $ali->id)->first()->status);

        $this->actingAs($admin)
            ->post(route('payments.mark-inactive-paid', $participant))
            ->assertRedirect();

        $this->assertSame(PaymentStatus::Paid, $participant->fresh()->payment_status);
    }

    public function test_housemate_cannot_add_an_expense(): void
    {
        [, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($ali)
            ->post(route('expenses.store'), [
                'name' => 'Secret bill',
                'category' => 'Other',
                'amount' => '10.00',
                'year_month' => '2026-09',
                'split_method' => 'equal',
                'responsible_user_ids' => [$ali->id],
            ])
            ->assertForbidden();
    }

    public function test_unverified_users_must_verify_before_using_the_app(): void
    {
        $user = User::factory()->unverified()->create();

        foreach (['onboarding', 'dashboard', 'notifications.index'] as $route) {
            $this->actingAs($user)
                ->get(route($route))
                ->assertRedirect(route('verification.notice'));
        }

        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    }
}
