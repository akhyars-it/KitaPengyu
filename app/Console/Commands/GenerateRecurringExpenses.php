<?php

namespace App\Console\Commands;

use App\Services\RecurringExpenseGenerator;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('expenses:generate-recurring {--date= : Generate as of this Y-m-d in Asia/Kuala_Lumpur}')]
#[Description('Duplicate due recurring expenses into the current month')]
class GenerateRecurringExpenses extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(RecurringExpenseGenerator $generator): int
    {
        $date = $this->option('date');
        $asOf = is_string($date) && $date !== ''
            ? Carbon::parse($date, 'Asia/Kuala_Lumpur')
            : null;

        $created = $generator->generate($asOf);

        $this->info("Generated {$created} recurring expense(s).");

        return self::SUCCESS;
    }
}
