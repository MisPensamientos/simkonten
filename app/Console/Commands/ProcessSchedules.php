<?php

namespace App\Console\Commands;

use App\Services\ScheduleAutomationService;
use Illuminate\Console\Command;

class ProcessSchedules extends Command
{
    protected $signature = 'simkonten:process-schedules {--dry-run : Report eligible records without changing data}';

    protected $description = 'Process deadline reminders and overdue content schedules.';

    public function handle(ScheduleAutomationService $automation): int
    {
        $report = $automation->process((bool) $this->option('dry-run'));

        $this->table(
            ['Processed', 'Overdue', 'Reminders', 'Notifications', 'Skipped', 'Errors'],
            [[
                $report['processed'],
                $report['overdue'],
                $report['reminders'],
                $report['notifications'],
                $report['skipped'],
                $report['errors'],
            ]],
        );

        return $report['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
