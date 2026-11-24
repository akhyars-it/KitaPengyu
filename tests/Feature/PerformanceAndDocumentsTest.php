<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\User;
use App\Notifications\PaymentConfirmedNotification;
use App\Support\DocumentStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class PerformanceAndDocumentsTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_shared_notifications_are_capped_with_a_total_count(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->seedNotifications($admin, 25);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->has('unread_notifications', User::NOTIFICATION_PREVIEW_LIMIT)
                ->where('unread_notifications_count', 25));

        $this->actingAs($admin)->getJson(route('notifications.index'))
            ->assertJsonCount(25, 'notifications')
            ->assertJsonPath('unread_count', 25);
    }

    public function test_mark_all_as_read_clears_every_unread_notification(): void
    {
        [$admin] = $this->createHouseWithAdmin();
        $this->seedNotifications($admin, 25);

        $this->actingAs($admin)->post(route('notifications.read-all'))->assertRedirect();

        $this->assertSame(0, $admin->unreadNotifications()->count());
    }

    public function test_housemate_outstanding_totals_use_a_constant_number_of_queries(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $members = collect(range(1, 2))->map(fn () => $this->addHousemate($house));
        $this->billEveryone($house, $admin, $members->all());

        $this->actingAs($admin)->get(route('housemates.index'))->assertOk(); // warm-up
        $few = $this->countQueries(fn () => $this->actingAs($admin)->get(route('housemates.index'))->assertOk());

        $members = $members->merge(collect(range(1, 6))->map(fn () => $this->addHousemate($house)));
        $this->billEveryone($house, $admin, $members->all());

        $many = $this->countQueries(fn () => $this->actingAs($admin)->get(route('housemates.index'))->assertOk());

        $this->assertSame($few, $many);
    }

    public function test_housemate_outstanding_totals_are_correct(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);
        $deleted = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);
        $otherHouse = Expense::factory()->create(['created_by' => $admin->id]);

        ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $ali->id, 'amount_sen' => 1000]);
        $pending = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);
        ExpenseParticipant::factory()->create(['expense_id' => $pending->id, 'user_id' => $ali->id, 'amount_sen' => 250, 'payment_status' => PaymentStatus::PendingVerification]);
        $paid = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);
        ExpenseParticipant::factory()->create(['expense_id' => $paid->id, 'user_id' => $ali->id, 'amount_sen' => 9999, 'payment_status' => PaymentStatus::Paid]);
        ExpenseParticipant::factory()->create(['expense_id' => $deleted->id, 'user_id' => $ali->id, 'amount_sen' => 7777]);
        ExpenseParticipant::factory()->create(['expense_id' => $otherHouse->id, 'user_id' => $ali->id, 'amount_sen' => 5555]);
        $deleted->delete();

        $members = $this->actingAs($admin)->get(route('housemates.index'))->viewData('page')['props']['members'];

        $this->assertSame(1250, collect($members)->firstWhere('user_id', $ali->id)['outstanding_sen']);
        $this->assertSame(0, collect($members)->firstWhere('user_id', $admin->id)['outstanding_sen']);
    }

    public function test_expense_pages_link_to_documents_without_signing_urls_up_front(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        [$expense, $share] = $this->expenseWithDocuments($house, $admin, $admin);

        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('temporaryUrl')->never();
        Storage::set(DocumentStorage::DISK, $disk);

        $expenseProps = $this->actingAs($admin)->get(route('expenses.show', $expense))->assertOk()->viewData('page')['props']['expense'];

        $this->assertSame(route('documents.show', ['expense-receipt', $expense->id]), $expenseProps['receipt_url']);
        $this->assertSame(route('documents.show', ['payment-proof', $share->id]), $expenseProps['participants'][0]['payment_proof_url']);

        $this->actingAs($admin)->get(route('payments.index'))->assertOk();
    }

    public function test_any_housemate_can_open_an_expense_receipt(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        [$expense] = $this->expenseWithDocuments($house, $admin, $admin);

        $response = $this->actingAs($ali)->get(route('documents.show', ['expense-receipt', $expense->id]));

        $response->assertRedirect();
        $this->assertStringContainsString('receipts/bill.pdf', $response->headers->get('Location'));
    }

    public function test_a_payment_proof_opens_only_for_its_owner_and_the_admin(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);
        [, $share] = $this->expenseWithDocuments($house, $admin, $ali);
        $url = route('documents.show', ['payment-proof', $share->id]);

        $this->actingAs($ali)->get($url)->assertRedirect();
        $this->actingAs($admin)->get($url)->assertRedirect();
        $this->actingAs($bala)->get($url)->assertNotFound();
    }

    public function test_documents_from_another_house_are_not_found(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        [$expense, $share] = $this->expenseWithDocuments($house, $admin, $admin);
        [$otherAdmin] = $this->createHouseWithAdmin();

        $this->actingAs($otherAdmin)->get(route('documents.show', ['expense-receipt', $expense->id]))->assertNotFound();
        $this->actingAs($otherAdmin)->get(route('documents.show', ['payment-proof', $share->id]))->assertNotFound();
    }

    public function test_missing_files_and_unknown_types_are_not_found(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'receipt_path' => null]);

        $this->actingAs($admin)->get(route('documents.show', ['expense-receipt', $expense->id]))->assertNotFound();
        $this->actingAs($admin)->get('/documents/batch-receipt/'.$expense->id)->assertNotFound();
    }

    public function test_a_signing_failure_only_affects_the_clicked_document(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        [$expense] = $this->expenseWithDocuments($house, $admin, $admin);

        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('temporaryUrl')->andThrow(new RuntimeException('signing broken'));
        Storage::set(DocumentStorage::DISK, $disk);

        $this->actingAs($admin)->get(route('expenses.show', $expense))->assertOk();
        $this->actingAs($admin)->get(route('documents.show', ['expense-receipt', $expense->id]))->assertServerError();
    }

    /**
     * @return array{0: Expense, 1: ExpenseParticipant}
     */
    private function expenseWithDocuments($house, User $admin, User $payer): array
    {
        $expense = Expense::factory()->create([
            'house_id' => $house->id, 'created_by' => $admin->id, 'receipt_path' => 'receipts/bill.pdf',
        ]);
        $share = ExpenseParticipant::factory()->create([
            'expense_id' => $expense->id, 'user_id' => $payer->id,
            'payment_status' => PaymentStatus::PendingVerification, 'payment_proof_path' => 'proofs/transfer.jpg',
        ]);

        return [$expense, $share];
    }

    /**
     * @param  list<User>  $members
     */
    private function billEveryone($house, User $admin, array $members): void
    {
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);

        foreach ($members as $member) {
            ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $member->id, 'amount_sen' => 100]);
        }
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function seedNotifications(User $user, int $count): void
    {
        $expense = Expense::factory()->create(['created_by' => $user->id]);
        $share = ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $user->id]);

        foreach (range(1, $count) as $i) {
            $user->notify(new PaymentConfirmedNotification($share, $user));
        }
    }
}
