<?php

namespace App\Console\Commands;

use App\Services\Publishing\ScheduledPublicationService;
use Illuminate\Console\Command;

class ProcessScheduledPublications extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'publishing:process-scheduled {--dry-run : Report eligible publications without changing data or dispatching jobs}';

    /**
     * The console command description.
     */
    protected $description = 'Process due scheduled publications and dispatch publishing jobs via Composio.';

    /**
     * Execute the console command.
     */
    public function handle(ScheduledPublicationService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info($dryRun ? 'Running scheduled publications in DRY-RUN mode...' : 'Processing scheduled publications...');

        $report = $service->process($dryRun);

        $this->table(
            ['Processed', 'Published', 'Skipped', 'Errors'],
            [[
                $report['processed'],
                $report['published'],
                $report['skipped'],
                $report['errors'],
            ]]
        );

        return $report['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
