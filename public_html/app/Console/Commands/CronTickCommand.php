<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CronTickCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kirb:cron-tick';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run Laravel scheduler and drain pending queued jobs in a single PHP CLI invocation';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->call('schedule:run');

        $connection = (string) config('queue.default', 'sync');
        if ($connection === 'sync') {
            return self::SUCCESS;
        }

        if ($connection === 'database') {
            $queueTable = (string) config('queue.connections.database.table', 'jobs');
            try {
                $hasReadyJobs = DB::table($queueTable)
                    ->where('available_at', '<=', time())
                    ->exists();
            } catch (\Throwable $e) {
                return self::SUCCESS;
            }

            if (!$hasReadyJobs) {
                return self::SUCCESS;
            }
        }

        $this->call('queue:work', [
            'connection' => $connection,
            '--stop-when-empty' => true,
            '--max-time' => 50,
            '--tries' => 3,
        ]);

        return self::SUCCESS;
    }
}
