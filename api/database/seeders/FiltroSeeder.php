<?php

namespace Database\Seeders;

use App\Services\FiltroSyncService;
use Illuminate\Database\Seeder;

class FiltroSeeder extends Seeder
{
    public function run()
    {
        app(FiltroSyncService::class)->syncDefaults();
    }
}
