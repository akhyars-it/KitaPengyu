<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Models\Deposit;
use App\Models\DepositDeduction;
use App\Models\House;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

/**
 * DomPDF compresses its output, so these tests capture the data the receipt
 * view is rendered with and assert on that view's HTML.
 */
class DepositReceiptPdfTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $receiptData = null;

    protected function setUp(): void
    {
        parent::setUp();

        View::composer('deposits.receipt', function ($view): void {
            $this->receiptData = $view->getData();
        });
    }

    public function test_a_refunded_receipt_shows_its_status_closing_date_and_refunded_amount(): void
    {
        [$admin, $deposit] = $this->depositWithDeduction();
        $this->travelTo(Carbon::parse('2026-11-20 15:45', 'Asia/Kuala_Lumpur'));
        $this->actingAs($admin)->post(route('deposits.refund', $deposit))->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2026-11-27 09:00', 'Asia/Kuala_Lumpur'));

        $html = $this->receiptHtml($admin, $deposit);

        $this->assertSame('Refunded', $this->receiptData['statusLabel']);
        $this->assertSame('20 Nov 2026, 3:45 PM', $this->receiptData['closedAt']);
        $this->assertStringContainsString('Final Refunded Amount', $html);
        $this->assertStringNotContainsString('Forfeited Amount', $html);
        $this->assertStringContainsString('RM850.00', $html);
        $this->assertStringContainsString('20 Nov 2026, 3:45 PM', $html);
    }

    public function test_a_forfeited_receipt_labels_the_amount_as_forfeited(): void
    {
        [$admin, $deposit] = $this->depositWithDeduction();
        $this->travelTo(Carbon::parse('2026-11-21 10:05', 'Asia/Kuala_Lumpur'));
        $this->actingAs($admin)->post(route('deposits.forfeit', $deposit))->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2026-11-27 09:00', 'Asia/Kuala_Lumpur'));

        $html = $this->receiptHtml($admin, $deposit);

        $this->assertSame('Forfeited', $this->receiptData['statusLabel']);
        $this->assertSame('21 Nov 2026, 10:05 AM', $this->receiptData['closedAt']);
        $this->assertStringContainsString('Forfeited Amount', $html);
        $this->assertStringNotContainsString('Final Refunded Amount', $html);
        $this->assertStringContainsString('RM850.00', $html);
    }

    public function test_a_deposit_closed_without_an_audit_entry_falls_back_to_its_last_update(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->travelTo(Carbon::parse('2026-10-02 08:30', 'Asia/Kuala_Lumpur'));
        $deposit = Deposit::factory()->forfeited()->create(['house_id' => $house->id, 'user_id' => $this->addHousemate($house)->id]);
        $this->travelTo(Carbon::parse('2026-11-27 09:00', 'Asia/Kuala_Lumpur'));

        $this->receiptHtml($admin, $deposit);

        $this->assertSame('02 Oct 2026, 8:30 AM', $this->receiptData['closedAt']);
    }

    private function receiptHtml(User $viewer, Deposit $deposit): string
    {
        $this->actingAs($viewer)->get(route('deposits.receipt', $deposit))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertNotNull($this->receiptData, 'The receipt view was not rendered.');

        return view('deposits.receipt', $this->receiptData)->render();
    }

    /**
     * @return array{0: User, 1: Deposit, 2: House}
     */
    private function depositWithDeduction(): array
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $this->addHousemate($house)->id,
            'amount_sen' => 100000,
            'status' => DepositStatus::Held,
        ]);
        DepositDeduction::factory()->create(['deposit_id' => $deposit->id, 'amount_sen' => 15000, 'description' => 'Broken lamp']);

        return [$admin, $deposit, $house];
    }
}
