<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\HouseMember;
use App\Support\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pages link here instead of embedding signed URLs, so a page view no
 * longer signs one URL per row. Each click is authorised and redirected to
 * a short-lived signed URL for that one file.
 */
class DocumentController extends Controller
{
    public const EXPENSE_RECEIPT = 'expense-receipt';

    public const PAYMENT_PROOF = 'payment-proof';

    public function __invoke(Request $request, string $type, int $id, DocumentStorage $documents): RedirectResponse
    {
        /** @var HouseMember $membership */
        $membership = $request->attributes->get('membership');

        $path = match ($type) {
            self::EXPENSE_RECEIPT => $this->expenseReceipt($id, $membership),
            self::PAYMENT_PROOF => $this->paymentProof($request, $id, $membership),
            default => abort(404),
        };

        abort_if($path === null || $path === '', 404);

        return redirect()->away($documents->temporaryUrl($path, minutes: 5));
    }

    /**
     * Any member of the expense's house may see its receipt.
     */
    private function expenseReceipt(int $id, HouseMember $membership): ?string
    {
        $expense = Expense::query()->where('house_id', $membership->house_id)->findOrFail($id);

        return $expense->receipt_path;
    }

    /**
     * Proofs are personal: only the payer and the House Admin.
     */
    private function paymentProof(Request $request, int $id, HouseMember $membership): ?string
    {
        $share = ExpenseParticipant::query()
            ->whereHas('expense', fn ($query) => $query->where('house_id', $membership->house_id))
            ->findOrFail($id);

        abort_unless($share->user_id === $request->user()->id || $membership->isAdmin(), 404);

        return $share->payment_proof_path;
    }

    public static function expenseReceiptUrl(Expense $expense): ?string
    {
        return $expense->receipt_path ? route('documents.show', [self::EXPENSE_RECEIPT, $expense->id]) : null;
    }

    public static function paymentProofUrl(ExpenseParticipant $share): ?string
    {
        return $share->payment_proof_path ? route('documents.show', [self::PAYMENT_PROOF, $share->id]) : null;
    }
}
