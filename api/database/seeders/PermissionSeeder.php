<?php

namespace Database\Seeders;

use App\Actions\PermissoesAction;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        PermissoesAction::generate();
    }
}
