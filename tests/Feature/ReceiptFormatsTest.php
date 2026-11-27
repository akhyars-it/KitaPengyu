<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\User;
use App\Support\DocumentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

/**
 * Uses real HEIC, HEIF and WebP files (tests/Fixtures/documents) because the
 * `mimes` rule checks file content with PHP's fileinfo, which a faked MIME
 * type would bypass.
 */
class ReceiptFormatsTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function phonePhotoFormats(): array
    {
        return [
            'HEIC (iPhone)' => ['photo.heic', 'heic'],
            'HEIF' => ['photo.heif', 'heif'],
            'WebP' => ['photo.webp', 'webp'],
        ];
    }

    #[DataProvider('phonePhotoFormats')]
    public function test_mark_paid_accepts_phone_photo_formats(string $fixture, string $storedExtension): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->share($house, $admin, $ali);

        $this->actingAs($ali)
            ->post(route('payments.mark-paid', $share), ['payment_proof' => $this->fixture($fixture)])
            ->assertSessionHasNoErrors();

        $path = $share->fresh()->payment_proof_path;
        $this->assertStringStartsWith('proofs/', $path);
        $this->assertStringEndsWith('.'.$storedExtension, $path);
        Storage::disk(DocumentStorage::DISK)->assertExists($path);
    }

    public function test_batch_payment_accepts_a_heic_receipt(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->share($house, $admin, $ali);

        $this->actingAs($ali)
            ->post(route('payments.store'), [
                'expense_participant_ids' => [$share->id],
                'receipt' => $this->fixture('photo.heic'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::PendingVerification, $share->fresh()->payment_status);
        $this->assertStringEndsWith('.heic', $share->fresh()->payment_proof_path);
    }

    public function test_expense_receipts_accept_webp(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'Water', 'category' => 'Water', 'amount' => '30.00', 'year_month' => '2026-11',
                'split_method' => 'equal', 'responsible_user_ids' => [$admin->id],
                'receipt' => $this->fixture('photo.webp'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertStringEndsWith('.webp', Expense::query()->sole()->receipt_path);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rejectedFiles(): array
    {
        return [
            'SVG' => ['drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'Windows executable' => ['setup.exe', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xff\xff\x00\x00"],
            'SVG renamed to .heic' => ['photo.heic', '<svg xmlns="http://www.w3.org/2000/svg"><rect/></svg>'],
        ];
    }

    #[DataProvider('rejectedFiles')]
    public function test_other_file_types_are_rejected_by_their_content(string $name, string $content): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->share($house, $admin, $ali);

        $this->actingAs($ali)
            ->post(route('payments.store'), [
                'expense_participant_ids' => [$share->id],
                'receipt' => $this->uploadWithContent($name, $content),
            ])
            ->assertSessionHasErrors(['receipt' => 'The receipt field must be a file of type: jpg, jpeg, png, webp, heic, heif, pdf.']);

        $this->assertSame(PaymentStatus::Unpaid, $share->fresh()->payment_status);
        $this->assertSame([], Storage::disk(DocumentStorage::DISK)->allFiles());
    }

    public function test_the_expense_page_labels_documents_by_format(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'receipt_path' => 'receipts/bill.pdf']);
        ExpenseParticipant::factory()->create([
            'expense_id' => $expense->id, 'user_id' => $ali->id,
            'payment_status' => PaymentStatus::PendingVerification, 'payment_proof_path' => 'proofs/transfer.heic',
        ]);

        $this->actingAs($ali)->get(route('expenses.show', $expense))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('expense.receipt_format', 'pdf')
                ->where('expense.participants.0.payment_proof_format', 'heic'));

        // Another housemate may not open the proof, so learns no format either.
        $this->actingAs($bala)->get(route('expenses.show', $expense))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('expense.participants.0.payment_proof_format', null)
                ->where('expense.participants.0.has_payment_proof', true));
    }

    public function test_the_payments_history_labels_proofs_by_format(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->share($house, $admin, $ali);
        $share->update(['payment_status' => PaymentStatus::PendingVerification, 'payment_proof_path' => 'payment-receipts/slip.webp']);

        $this->actingAs($ali)->get(route('payments.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('history.0.payment_proof_format', 'image'));
    }

    public function test_the_edit_form_labels_the_current_receipt(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'receipt_path' => 'receipts/bill.png']);
        ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $admin->id]);

        $this->actingAs($admin)->get(route('expenses.edit', $expense))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('expense.receipt_format', 'image'));
    }

    public function test_an_empty_legacy_proof_path_is_not_shown_as_attached(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->share($house, $admin, $ali);
        $share->update(['payment_status' => PaymentStatus::Paid, 'payment_proof_path' => '']);

        $this->actingAs($admin)->get(route('expenses.show', $share->expense_id))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('expense.participants.0.has_payment_proof', false)
                ->where('expense.participants.0.payment_proof_format', null));
    }

    private function fixture(string $name): UploadedFile
    {
        $copy = tempnam(sys_get_temp_dir(), 'receipt');
        copy(base_path('tests/Fixtures/documents/'.$name), $copy);

        return new UploadedFile($copy, $name, null, null, true);
    }

    /**
     * A real file, unlike UploadedFile::fake(), whose MIME type is guessed
     * from the name and so would let a renamed SVG pass.
     */
    private function uploadWithContent(string $name, string $content): UploadedFile
    {
        $copy = tempnam(sys_get_temp_dir(), 'receipt');
        file_put_contents($copy, $content);

        return new UploadedFile($copy, $name, null, null, true);
    }

    private function share(House $house, User $admin, User $payer): ExpenseParticipant
    {
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'amount_sen' => 5000]);

        return ExpenseParticipant::factory()->create([
            'expense_id' => $expense->id, 'user_id' => $payer->id, 'amount_sen' => 5000, 'payment_status' => PaymentStatus::Unpaid,
        ]);
    }
}
