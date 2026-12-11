<?php

use App\Actions\PermissoesAction;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('permissions:generate', function () {
    $criadas = PermissoesAction::generate();

    $this->info($criadas ? 'Criadas: '.implode(', ', $criadas) : 'Nada a criar');
})->purpose('Sincroniza as permissões dos controllers (idempotente, não remove nada)');
