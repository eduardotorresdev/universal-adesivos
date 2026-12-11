<?php

namespace Database\Seeders;

use App\Models\Cidade;
use Illuminate\Database\Seeder;

class CidadeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Cidade::truncate();

        $cidadesDump = file_get_contents(database_path('data/cidades.json'));
        $cidades = json_decode($cidadesDump);

        $id = 1;

        foreach ($cidades as $cidade) {
            Cidade::create([
                'id' => $id++,
                'nome' => $cidade->nome,
                'estado_id' => $cidade->estado_id,
            ]);
        }
    }
}
