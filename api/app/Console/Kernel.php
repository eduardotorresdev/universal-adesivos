<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Logout por aparelho (#10) não apaga mais todos os tokens: limpa os expirados há mais de 1 dia.
        $schedule->command('sanctum:prune-expired --hours=24')->daily();

        // Campanhas (#102, ADR 0023): sem fila nem worker, o envio roda aqui. A trava expira em 5/10 min.
        $schedule->command('campanhas:enviar')->everyMinute()->withoutOverlapping(5);
        $schedule->command('campanhas:recibos')->everyFifteenMinutes()->withoutOverlapping(10);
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
