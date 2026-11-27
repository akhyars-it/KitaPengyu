<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseParticipant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class ConvertEmptyDocumentPathsToNullTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_migration_converts_empty_string_paths_to_null_without_touching_real_paths(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $mate = $this->addHousemate($house);

        $emptyReceipt = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'receipt_path' => 'receipts/keep-me.pdf',
        ]);
        $keptReceipt = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'receipt_path' => 'receipts/real-bill.pdf',
        ]);
        $emptyProofExpense = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
        ]);
        $keptProofExpense = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
        ]);

        $emptyProof = ExpenseParticipant::factory()->create([
            'expense_id' => $emptyProofExpense->id,
            'user_id' => $mate->id,
            'payment_proof_path' => 'proofs/keep-me.png',
        ]);
        $keptProof = ExpenseParticipant::factory()->create([
            'expense_id' => $keptProofExpense->id,
            'user_id' => $mate->id,
            'payment_proof_path' => 'proofs/real-slip.png',
        ]);

        // Bypass Eloquent so empty strings land in the DB as legacy rows did.
        DB::table('expenses')->where('id', $emptyReceipt->id)->update(['receipt_path' => '']);
        DB::table('expense_participants')->where('id', $emptyProof->id)->update(['payment_proof_path' => '']);

        $this->assertSame('', DB::table('expenses')->where('id', $emptyReceipt->id)->value('receipt_path'));
        $this->assertSame('', DB::table('expense_participants')->where('id', $emptyProof->id)->value('payment_proof_path'));

        $migration = require database_path('migrations/2026_11_27_162326_convert_empty_document_paths_to_null.php');
        $migration->up();

        $this->assertNull(DB::table('expenses')->where('id', $emptyReceipt->id)->value('receipt_path'));
        $this->assertNull(DB::table('expense_participants')->where('id', $emptyProof->id)->value('payment_proof_path'));
        $this->assertSame(
            'receipts/real-bill.pdf',
            DB::table('expenses')->where('id', $keptReceipt->id)->value('receipt_path'),
        );
        $this->assertSame(
            'proofs/real-slip.png',
            DB::table('expense_participants')->where('id', $keptProof->id)->value('payment_proof_path'),
        );
    }
}
