<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\Payment;
use App\Models\User;
use App\Services\ExpenseService;
use App\Support\DocumentStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class DocumentUploadTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_admin_can_attach_a_receipt_when_creating_an_expense(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $receipt = UploadedFile::fake()->image('electricity.jpg');

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'Electricity',
                'category' => 'Electricity',
                'amount' => '100.00',
                'year_month' => '2026-10',
                'split_method' => 'equal',
                'responsible_user_ids' => [$admin->id],
                'receipt' => $receipt,
            ])
            ->assertRedirect();

        $expense = Expense::query()->first();

        $this->assertNotNull($expense->receipt_path);
        $this->assertStringStartsWith('receipts/', $expense->receipt_path);
        Storage::disk(DocumentStorage::DISK)->assertExists($expense->receipt_path);
    }

    public function test_admin_can_replace_a_receipt_on_an_unpaid_expense(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Water',
            'category' => 'Water',
            'amount' => '20.00',
            'year_month' => '2026-10',
            'split_method' => 'equal',
            'responsible_user_ids' => [$admin->id],
            'receipt' => UploadedFile::fake()->image('old.png'),
        ]);

        $expense = Expense::query()->first();
        $originalPath = $expense->receipt_path;

        $this->actingAs($admin)
            ->put(route('expenses.update', $expense), [
                'name' => 'Water',
                'category' => 'Water',
                'amount' => '20.00',
                'year_month' => '2026-10',
                'split_method' => 'equal',
                'responsible_user_ids' => [$admin->id],
                'receipt' => UploadedFile::fake()->create('new.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $expense->refresh();

        $this->assertNotSame($originalPath, $expense->receipt_path);
        $this->assertStringStartsWith('receipts/', $expense->receipt_path);
        Storage::disk(DocumentStorage::DISK)->assertExists($expense->receipt_path);
        Storage::disk(DocumentStorage::DISK)->assertMissing($originalPath);
    }

    public function test_receipt_upload_rejects_invalid_types_and_oversized_files(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'Gas',
                'category' => 'Gas',
                'amount' => '10.00',
                'year_month' => '2026-10',
                'split_method' => 'equal',
                'responsible_user_ids' => [$admin->id],
                'receipt' => UploadedFile::fake()->create('notes.txt', 20, 'text/plain'),
            ])
            ->assertSessionHasErrors('receipt');

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'Gas',
                'category' => 'Gas',
                'amount' => '10.00',
                'year_month' => '2026-10',
                'split_method' => 'equal',
                'responsible_user_ids' => [$admin->id],
                'receipt' => UploadedFile::fake()->create('huge.pdf', 5121, 'application/pdf'),
            ])
            ->assertSessionHasErrors('receipt');
    }

    public function test_housemate_can_optionally_upload_proof_when_marking_paid(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'WiFi',
            'category' => 'WiFi / Internet',
            'amount' => '50.00',
            'year_month' => '2026-10',
            'split_method' => 'equal',
            'responsible_user_ids' => [$ali->id],
        ]);

        $participant = ExpenseParticipant::query()->where('user_id', $ali->id)->first();

        $this->actingAs($ali)
            ->post(route('payments.mark-paid', $participant), [
                'payment_proof' => UploadedFile::fake()->image('duitnow.png'),
            ])
            ->assertRedirect();

        $participant->refresh();

        $this->assertSame(PaymentStatus::PendingVerification, $participant->payment_status);
        $this->assertNotNull($participant->payment_proof_path);
        $this->assertStringStartsWith('proofs/', $participant->payment_proof_path);
        Storage::disk(DocumentStorage::DISK)->assertExists($participant->payment_proof_path);
    }

    public function test_mark_as_paid_still_works_without_a_proof_file(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Cleaning',
            'category' => 'Cleaning',
            'amount' => '30.00',
            'year_month' => '2026-10',
            'split_method' => 'equal',
            'responsible_user_ids' => [$ali->id],
        ]);

        $participant = ExpenseParticipant::query()->where('user_id', $ali->id)->first();

        $this->actingAs($ali)
            ->post(route('payments.mark-paid', $participant))
            ->assertRedirect();

        $this->assertSame(PaymentStatus::PendingVerification, $participant->fresh()->payment_status);
        $this->assertNull($participant->fresh()->payment_proof_path);
    }

    public function test_expense_show_exposes_temporary_document_urls(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Rent',
            'category' => 'House Rent',
            'amount' => '2300.00',
            'year_month' => '2026-10',
            'split_method' => 'equal',
            'responsible_user_ids' => [$admin->id],
            'receipt' => UploadedFile::fake()->image('rent.jpg'),
        ]);

        $expense = Expense::query()->first();
        $participant = $expense->participants()->first();

        $this->actingAs($admin)
            ->post(route('payments.mark-paid', $participant), [
                'payment_proof' => UploadedFile::fake()->create('transfer.pdf', 80, 'application/pdf'),
            ]);

        $this->actingAs($admin)
            ->get(route('expenses.show', $expense))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Expenses/Show')
                ->has('expense.receipt_url')
                ->has('expense.participants.0.payment_proof_url')
            );
    }

    public function test_a_failed_split_while_replacing_a_receipt_keeps_the_old_file(): void
    {
        [$admin, $house, $expense, $ali] = $this->expenseWithReceipt();
        $originalPath = $expense->receipt_path;

        $this->actingAs($admin)
            ->put(route('expenses.update', $expense), [
                ...$this->expensePayload(),
                'split_method' => 'custom',
                'responsible_user_ids' => [$admin->id, $ali->id],
                'custom_amounts' => [$admin->id => '5.00', $ali->id => '5.00'], // total is RM20
                'receipt' => UploadedFile::fake()->create('new.pdf', 120, 'application/pdf'),
            ])
            ->assertSessionHasErrors('participants');

        $this->assertSame($originalPath, $expense->fresh()->receipt_path);
        Storage::disk(DocumentStorage::DISK)->assertExists($originalPath);
        $this->assertSame([$originalPath], Storage::disk(DocumentStorage::DISK)->allFiles());
    }

    public function test_a_failed_split_when_creating_an_expense_uploads_nothing(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                ...$this->expensePayload(),
                'split_method' => 'custom',
                'responsible_user_ids' => [$admin->id, $ali->id],
                'custom_amounts' => [$admin->id => '1.00', $ali->id => '1.00'],
                'receipt' => UploadedFile::fake()->image('receipt.jpg'),
            ])
            ->assertSessionHasErrors('participants');

        $this->assertSame([], Storage::disk(DocumentStorage::DISK)->allFiles());
    }

    public function test_a_database_failure_while_replacing_a_receipt_removes_the_new_upload(): void
    {
        [$admin, $house, $expense] = $this->expenseWithReceipt();
        $originalPath = $expense->receipt_path;
        Expense::updating(fn () => throw new RuntimeException('simulated database failure'));

        try {
            app(ExpenseService::class)->update(
                $expense,
                $house,
                $admin,
                $this->serviceAttributes(),
                [$admin->id],
                receipt: UploadedFile::fake()->create('new.pdf', 120, 'application/pdf'),
            );
            $this->fail('The simulated failure should have propagated.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($originalPath, $expense->fresh()->receipt_path);
        $this->assertSame([$originalPath], Storage::disk(DocumentStorage::DISK)->allFiles());
    }

    public function test_a_payment_arriving_mid_edit_keeps_the_old_receipt_and_removes_the_new_upload(): void
    {
        [$admin, $house, $expense] = $this->expenseWithReceipt();
        $originalPath = $expense->receipt_path;
        $expense->participants()->update(['payment_status' => PaymentStatus::PendingVerification]);

        try {
            app(ExpenseService::class)->update(
                $expense,
                $house,
                $admin,
                $this->serviceAttributes(),
                [$admin->id],
                receipt: UploadedFile::fake()->create('new.pdf', 120, 'application/pdf'),
            );
            $this->fail('A locked expense must not be updated.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame([$originalPath], Storage::disk(DocumentStorage::DISK)->allFiles());
    }

    public function test_signed_urls_never_fall_back_to_a_permanent_url(): void
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('temporaryUrl')->andThrow(new RuntimeException('signing not supported'));
        $disk->shouldNotReceive('url');
        Storage::set(DocumentStorage::DISK, $disk);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Could not create a signed URL');

        app(DocumentStorage::class)->temporaryUrl('receipts/private.pdf');
    }

    public function test_models_no_longer_serialize_unsigned_document_urls(): void
    {
        [$admin, $house, $expense] = $this->expenseWithReceipt();
        $participant = $expense->participants()->first();
        $participant->update(['payment_proof_path' => 'proofs/p.jpg']);
        $payment = Payment::query()->create([
            'user_id' => $admin->id, 'house_id' => $house->id, 'amount_sen' => 2000,
            'receipt_path' => 'payment-receipts/r.jpg', 'paid_at' => now(),
        ]);

        $this->assertArrayNotHasKey('receipt_url', $expense->fresh()->toArray());
        $this->assertArrayNotHasKey('payment_proof_url', $participant->fresh()->toArray());
        $this->assertArrayNotHasKey('receipt_url', $payment->fresh()->toArray());
    }

    public function test_documents_use_one_private_disk(): void
    {
        $this->assertSame('documents', DocumentStorage::DISK);
        $this->assertSame('private', config('filesystems.disks.documents.visibility'));
        $this->assertTrue(config('filesystems.disks.documents.throw'));
        $this->assertArrayNotHasKey('supabase', config('filesystems.disks'));
    }

    /**
     * @return array{0: User, 1: House, 2: Expense, 3: User}
     */
    private function expenseWithReceipt(): array
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            ...$this->expensePayload(),
            'receipt' => UploadedFile::fake()->image('old.png'),
        ])->assertSessionHasNoErrors();

        $expense = Expense::query()->sole();
        Storage::disk(DocumentStorage::DISK)->assertExists($expense->receipt_path);

        return [$admin, $house, $expense, $ali];
    }

    /**
     * @return array<string, mixed>
     */
    private function expensePayload(): array
    {
        return [
            'name' => 'Water',
            'category' => 'Water',
            'amount' => '20.00',
            'year_month' => '2026-10',
            'split_method' => 'equal',
            'responsible_user_ids' => [User::query()->value('id')],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serviceAttributes(): array
    {
        return [
            'name' => 'Water',
            'category' => 'Water',
            'amount_sen' => 2000,
            'year_month' => '2026-10',
            'split_method' => 'equal',
        ];
    }

    public function test_payment_proofs_are_only_visible_to_their_owner_and_the_admin(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'amount_sen' => 2000]);
        $aliShare = ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $ali->id, 'amount_sen' => 1000]);
        ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $bala->id, 'amount_sen' => 1000]);

        $this->actingAs($ali)->post(route('payments.mark-paid', $aliShare), [
            'payment_proof' => UploadedFile::fake()->image('transfer.jpg'),
        ])->assertSessionHasNoErrors();

        $proofFor = fn (User $viewer) => collect(
            $this->actingAs($viewer)->get(route('expenses.show', $expense))->viewData('page')['props']['expense']['participants'],
        )->firstWhere('user_id', $ali->id);

        $this->assertNotNull($proofFor($ali)['payment_proof_url']);
        $this->assertNotNull($proofFor($admin)['payment_proof_url']);

        $asBala = $proofFor($bala);
        $this->assertNull($asBala['payment_proof_url']);
        $this->assertTrue($asBala['has_payment_proof']);
    }

    public function test_raw_storage_paths_are_never_sent_to_the_client(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $expense = Expense::factory()->create([
            'house_id' => $house->id, 'created_by' => $admin->id, 'receipt_path' => 'receipts/secret-receipt.jpg',
        ]);
        ExpenseParticipant::factory()->create([
            'expense_id' => $expense->id, 'user_id' => $admin->id, 'payment_proof_path' => 'proofs/secret-proof.jpg',
        ]);

        foreach ([route('expenses.show', $expense), route('expenses.edit', $expense), route('payments.index')] as $url) {
            $props = json_encode($this->actingAs($admin)->get($url)->assertOk()->viewData('page')['props']);

            $this->assertStringNotContainsString('payment_proof_path', $props, $url);
            $this->assertStringNotContainsString('receipt_path', $props, $url);
            $this->assertStringNotContainsString('"proofs\/secret-proof.jpg"', $props, $url);
            $this->assertStringNotContainsString('"receipts\/secret-receipt.jpg"', $props, $url);
        }
    }
}
