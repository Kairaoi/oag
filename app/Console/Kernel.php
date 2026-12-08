<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Needs the server's cron to run `php artisan schedule:run` every minute.
        $schedule->command('appeals:remind-deadline')->dailyAt('07:00')->timezone('Pacific/Tarawa');
        $schedule->command('hearings:remind-ptc')->dailyAt('07:00')->timezone('Pacific/Tarawa');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
