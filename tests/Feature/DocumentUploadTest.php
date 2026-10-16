<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Support\DocumentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
                ->where('expense.receipt_path', $expense->fresh()->receipt_path)
                ->has('expense.receipt_url')
                ->where('expense.participants.0.payment_proof_path', $participant->fresh()->payment_proof_path)
                ->has('expense.participants.0.payment_proof_url')
            );
    }
}
