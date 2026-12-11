<?php

namespace Database\Seeders;

use App\Models\Estado;
use Illuminate\Database\Seeder;

class EstadoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Estado::truncate();

        $estadosDump = file_get_contents(database_path('data/estados.json'));
        $estados = json_decode($estadosDump);

        foreach ($estados as $id => $estado) {
            Estado::create([
                'id' => $id,
                'nome' => $estado->nome,
                'uf' => $estado->uf,
            ]);
        }
    }
}
