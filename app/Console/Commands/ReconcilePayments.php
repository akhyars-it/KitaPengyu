<?php

namespace App\Console\Commands;

use App\Services\PaymentReconciler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:reconcile')]
#[Description('Check that every batch payment equals the sum of its allocations and shares.')]
class ReconcilePayments extends Command
{
    public function handle(PaymentReconciler $reconciler): int
    {
        $mismatches = $reconciler->mismatches();

        if ($mismatches->isEmpty()) {
            $this->info('All payments reconcile.');

            return self::SUCCESS;
        }

        foreach ($mismatches as $paymentId => $problem) {
            $this->error("Payment {$paymentId}: {$problem}");
        }

        return self::FAILURE;
    }
}
