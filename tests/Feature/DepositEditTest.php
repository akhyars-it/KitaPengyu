<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Http\Controllers\DepositController;
use App\Http\Requests\Deposit\UpdateDepositRequest;
use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\House;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class DepositEditTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_admin_can_edit_a_held_deposits_name_and_amount(): void
    {
        [$admin, $house, $deposit, $ali] = $this->heldDeposit(100000);

        $this->actingAs($admin)
            ->patch(route('deposits.update', $deposit), ['name' => 'Key deposit', 'amount' => '1250.50'])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Deposit updated.');

        $deposit->refresh();
        $this->assertSame('Key deposit', $deposit->name);
        $this->assertSame(125050, $deposit->amount_sen);
        $this->assertSame($ali->id, $deposit->user_id);
        $this->assertSame(DepositStatus::Held, $deposit->status);
    }

    public function test_the_edit_is_audited_with_old_and_new_values(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(100000);

        $this->actingAs($admin)
            ->patch(route('deposits.update', $deposit), ['name' => 'Key deposit', 'amount' => '800.00']);

        $log = AuditLog::query()->where('action', 'deposit_updated')->sole();
        $this->assertSame($house->id, $log->house_id);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($deposit->id, $log->subject_id);
        $this->assertSame([
            'old' => ['name' => 'Security deposit', 'amount_sen' => 100000],
            'new' => ['name' => 'Key deposit', 'amount_sen' => 80000],
        ], $log->properties);
    }

    public function test_the_amount_cannot_go_below_what_was_already_deducted(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(100000);
        $deposit->deductions()->create(['amount_sen' => 30000, 'description' => 'Repainting']);

        $this->actingAs($admin)
            ->patch(route('deposits.update', $deposit), ['name' => 'Security deposit', 'amount' => '299.99'])
            ->assertSessionHasErrors(['amount' => 'Amount cannot be less than the RM300.00 already deducted.']);

        $this->assertSame(100000, $deposit->fresh()->amount_sen);
        $this->assertFalse(AuditLog::query()->where('action', 'deposit_updated')->exists());
    }

    public function test_the_amount_may_equal_what_was_already_deducted(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(100000);
        $deposit->deductions()->create(['amount_sen' => 30000, 'description' => 'Repainting']);

        $this->actingAs($admin)
            ->patch(route('deposits.update', $deposit), ['name' => 'Security deposit', 'amount' => '300.00'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $deposit->fresh()->netRefundableSen());
    }

    /**
     * @return array<string, array{DepositStatus}>
     */
    public static function closedStatuses(): array
    {
        return [
            'refunded' => [DepositStatus::Refunded],
            'forfeited' => [DepositStatus::Forfeited],
        ];
    }

    #[DataProvider('closedStatuses')]
    public function test_closed_deposits_cannot_be_edited(DepositStatus $status): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(100000);
        $deposit->update(['status' => $status]);

        $this->actingAs($admin)
            ->patch(route('deposits.update', $deposit), ['name' => 'Renamed', 'amount' => '50.00'])
            ->assertSessionHasErrors(['deposit' => 'Only held deposits can be edited.']);

        $this->assertSame(['Security deposit', 100000], [$deposit->fresh()->name, $deposit->fresh()->amount_sen]);
    }

    public function test_a_housemate_cannot_edit_a_deposit(): void
    {
        [$admin, $house, $deposit, $ali] = $this->heldDeposit(100000);

        // Not even their own.
        $this->actingAs($ali)
            ->patch(route('deposits.update', $deposit), ['name' => 'Mine', 'amount' => '1.00'])
            ->assertForbidden();

        $this->assertSame(100000, $deposit->fresh()->amount_sen);
    }

    public function test_an_admin_cannot_edit_another_houses_deposit(): void
    {
        [, , $deposit] = $this->heldDeposit(100000);
        [$otherAdmin] = $this->createHouseWithAdmin();

        $this->actingAs($otherAdmin)
            ->patch(route('deposits.update', $deposit), ['name' => 'Taken', 'amount' => '1.00'])
            ->assertNotFound();

        $this->assertSame(['Security deposit', 100000], [$deposit->fresh()->name, $deposit->fresh()->amount_sen]);
    }

    public function test_the_tenant_cannot_be_changed(): void
    {
        [$admin, $house, $deposit, $ali] = $this->heldDeposit(100000);
        $bala = $this->addHousemate($house);

        $this->actingAs($admin)
            ->patch(route('deposits.update', $deposit), ['name' => 'Security deposit', 'amount' => '900.00', 'user_id' => $bala->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($ali->id, $deposit->fresh()->user_id);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'missing name' => [['name' => '', 'amount' => '10.00'], 'name'],
            'name too long' => [['name' => str_repeat('a', 256), 'amount' => '10.00'], 'name'],
            'missing amount' => [['name' => 'Deposit', 'amount' => ''], 'amount'],
            'zero amount' => [['name' => 'Deposit', 'amount' => '0.00'], 'amount'],
            'three decimals' => [['name' => 'Deposit', 'amount' => '10.005'], 'amount'],
            'over RM 1,000,000' => [['name' => 'Deposit', 'amount' => '1000000.01'], 'amount'],
        ];
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $input, string $field): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(100000);

        $this->actingAs($admin)
            ->patch(route('deposits.update', $deposit), $input)
            ->assertSessionHasErrors($field);

        $this->assertSame(['Security deposit', 100000], [$deposit->fresh()->name, $deposit->fresh()->amount_sen]);
    }

    public function test_the_maximum_amount_is_accepted(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(100000);

        $this->actingAs($admin)
            ->patch(route('deposits.update', $deposit), ['name' => 'Deposit', 'amount' => '1000000.00'])
            ->assertSessionHasNoErrors();

        $this->assertSame(100_000_000, $deposit->fresh()->amount_sen);
    }

    public function test_an_edit_from_a_stale_page_cannot_reopen_a_deposit_closed_meanwhile(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(100000);
        $stale = $deposit->fresh();
        $deposit->update(['status' => DepositStatus::Refunded]);

        // The stale copy still believes the deposit is held.
        $this->expectValidation(fn () => $this->edit($admin, $house, $stale, '50.00'));

        $this->assertSame(100000, $deposit->fresh()->amount_sen);
    }

    public function test_an_edit_from_a_stale_page_is_checked_against_deductions_added_meanwhile(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(100000);
        $stale = $deposit->fresh();
        $stale->setRelation('deductions', collect());
        $deposit->deductions()->create(['amount_sen' => 70000, 'description' => 'Broken door']);

        // The stale copy has no deductions loaded, so RM 500 would look fine.
        $this->expectValidation(fn () => $this->edit($admin, $house, $stale, '500.00'));

        $this->assertSame(100000, $deposit->fresh()->amount_sen);
    }

    /**
     * @return array{0: User, 1: House, 2: Deposit, 3: User}
     */
    private function heldDeposit(int $amountSen): array
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => $amountSen,
            'status' => DepositStatus::Held,
        ]);

        return [$admin, $house, $deposit, $ali];
    }

    /**
     * Call the controller with a model loaded before another change landed,
     * as two admins saving at once would.
     */
    private function edit(User $admin, House $house, Deposit $deposit, string $amount): void
    {
        $request = UpdateDepositRequest::create('/', 'PATCH', ['name' => 'Security deposit', 'amount' => $amount]);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $admin);
        $request->attributes->set('house', $house);
        $request->validateResolved();

        app(DepositController::class)->update($request, $deposit);
    }

    private function expectValidation(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected a validation error.');
    }
}
