<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Prune expired file sessions hourly so 10k+ user traffic does not stall GC lotteries
        $schedule->call(function () {
            if (config('session.driver') !== 'file') {
                return;
            }
            $sessionPath = config('session.files');
            if (!is_string($sessionPath) || !is_dir($sessionPath)) {
                return;
            }
            $cutoff = time() - ((int) config('session.lifetime', 120) * 60);
            $deleted = 0;
            foreach (new \DirectoryIterator($sessionPath) as $file) {
                if ($file->isFile() && $file->getFilename()[0] !== '.' && $file->getMTime() < $cutoff) {
                    @unlink($file->getPathname());
                    if (++$deleted >= 2000) {
                        break;
                    }
                }
            }
        })->name('sessions-prune-expired')->hourly()->withoutOverlapping();

        // give back the stock of online payments that were never finished
        $schedule->command('kirb:cancel-stale-orders')->hourly()->withoutOverlapping();

        // nightly database copy; uploaded files once a week
        $schedule->command('kirb:backup')->days([1, 2, 3, 4, 5, 6])->at('01:00')->withoutOverlapping();
        $schedule->command('kirb:backup --uploads')->sundays()->at('01:00')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
