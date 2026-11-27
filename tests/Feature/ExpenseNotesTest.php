<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class ExpenseNotesTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_notes_are_saved_when_creating_an_expense(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->post(route('expenses.store'), $this->payload($admin, ['notes' => 'Meter reading 4512 kWh']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Meter reading 4512 kWh', Expense::query()->sole()->notes);
    }

    public function test_the_edit_form_is_prefilled_with_the_saved_notes(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $expense = $this->expenseWithNotes($admin, $house->id, 'Pay before the 5th');

        $this->actingAs($admin)
            ->get(route('expenses.edit', $expense))
            ->assertInertia(fn ($page) => $page
                ->component('Expenses/Form')
                ->where('expense.notes', 'Pay before the 5th'));
    }

    public function test_notes_can_be_changed_and_cleared_on_update(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $expense = $this->expenseWithNotes($admin, $house->id, 'Old note');

        $this->actingAs($admin)
            ->put(route('expenses.update', $expense), $this->payload($admin, ['notes' => 'New note']))
            ->assertSessionHasNoErrors();
        $this->assertSame('New note', $expense->fresh()->notes);

        $this->actingAs($admin)
            ->put(route('expenses.update', $expense), $this->payload($admin, ['notes' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull($expense->fresh()->notes);
    }

    public function test_the_expense_page_shows_the_notes_to_housemates(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = $this->expenseWithNotes($admin, $house->id, 'Shared with the upstairs unit');

        $this->actingAs($ali)
            ->get(route('expenses.show', $expense))
            ->assertInertia(fn ($page) => $page->where('expense.notes', 'Shared with the upstairs unit'));
    }

    public function test_notes_longer_than_2000_characters_are_rejected(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->post(route('expenses.store'), $this->payload($admin, ['notes' => str_repeat('x', 2001)]))
            ->assertSessionHasErrors('notes');

        $this->assertSame(0, Expense::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(User $admin, array $overrides = []): array
    {
        return [
            'name' => 'Electricity',
            'category' => 'Electricity',
            'amount' => '120.00',
            'year_month' => '2026-11',
            'split_method' => 'equal',
            'responsible_user_ids' => [$admin->id],
            ...$overrides,
        ];
    }

    private function expenseWithNotes(User $admin, int $houseId, string $notes): Expense
    {
        $expense = Expense::factory()->create([
            'house_id' => $houseId,
            'created_by' => $admin->id,
            'notes' => $notes,
        ]);
        $expense->participants()->create(['user_id' => $admin->id, 'amount_sen' => $expense->amount_sen, 'payment_status' => 'unpaid']);

        return $expense;
    }
}
