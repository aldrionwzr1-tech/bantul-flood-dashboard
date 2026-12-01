<?php

namespace App\Console\Commands;

use App\Services\AppCycleSyncService;
use Illuminate\Console\Command;

class ResetSyncCycleCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bantul:cycle-reset
                            {--status : Hanya tampilkan status siklus sinkronisasi saat ini tanpa mereset}
                            {--cycle-id= : Tentukan identifier siklus kustom}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kelola dan reset siklus sinkronisasi API Bantul Flood Intelligence (On-First-Open Sync)';

    /**
     * Execute the console command.
     */
    public function handle(AppCycleSyncService $cycleService): int
    {
        $this->info('================================================================');
        $this->info('  Bantul Flood Intelligence — Pengelola Siklus Sinkronisasi API');
        $this->info('================================================================');

        if ($this->option('status')) {
            $state = $cycleService->getCycleState();
            $this->displayCycleStatus($state);

            return self::SUCCESS;
        }

        $customCycleId = $this->option('cycle-id');
        $newState = $cycleService->resetCycle($customCycleId, 'CLI_COMMAND_RESET');

        $this->info('✓ Siklus sinkronisasi berhasil di-reset ke status IDLE.');
        $this->displayCycleStatus($newState);

        return self::SUCCESS;
    }

    protected function displayCycleStatus(array $state): void
    {
        $rows = [
            ['Cycle ID', $state['cycle_id'] ?? '-'],
            ['Status', $state['status'] ?? '-'],
            ['Trigger Source', $state['trigger_source'] ?? '-'],
            ['Execution Mode', $state['execution_mode'] ?? '-'],
            ['Triggered At', $state['triggered_at'] ?? '-'],
            ['Completed At', $state['completed_at'] ?? '-'],
            ['Synced Count', $state['synced_count'] ?? 0],
            ['Failed Count', $state['failed_count'] ?? 0],
            ['Last Error', $state['last_error'] ?? '-'],
            ['Retry After', $state['retry_after'] ?? '-'],
        ];

        $this->table(['Atribut Siklus', 'Nilai'], $rows);
    }
}
