<?php

namespace Database\Seeders;

use App\Models\Status;
use Illuminate\Database\Seeder;

class StatusSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Status::truncate();

        $tipos = [
            [
                'title' => 'Ativo',
                'class' => 'active',
            ],
            [
                'title' => 'Inativo',
                'class' => 'danger',
            ],
            [
                'title' => 'Criado',
                'class' => 'info',
            ],
            [
                'title' => 'Em preparação',
                'class' => 'warning',
            ],
            [
                'title' => 'Concluído',
                'class' => 'success',
            ],
        ];

        foreach ($tipos as $tipo) {
            Status::create($tipo);
        }
    }
}
