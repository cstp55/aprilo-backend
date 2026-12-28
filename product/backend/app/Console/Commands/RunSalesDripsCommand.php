<?php

namespace App\Console\Commands;

use App\Services\Sales\SalesDripRunnerService;
use Illuminate\Console\Command;

class RunSalesDripsCommand extends Command
{
    protected $signature = 'sales:run-drips {--org= : Optional organization UUID}';

    protected $description = 'Dispatch due Aprilo Sales automated drip follow-up messages';

    public function handle(SalesDripRunnerService $runner): int
    {
        $orgId = $this->option('org') ? (string) $this->option('org') : null;
        $summary = $runner->runDue($orgId);

        $this->info(sprintf(
            'Aprilo Sales drips complete: processed=%d sent=%d skipped_paused=%d completed=%d',
            $summary['processed'],
            $summary['sent'],
            $summary['skipped_paused'],
            $summary['completed']
        ));

        return self::SUCCESS;
    }
}
