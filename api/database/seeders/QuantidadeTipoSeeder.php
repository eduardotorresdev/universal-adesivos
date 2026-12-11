<?php

namespace Database\Seeders;

use App\Models\QuantidadeTipo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class QuantidadeTipoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        QuantidadeTipo::truncate();

        $tipos = [
            [
                'title' => 'Unidade',
                'template' => 'unidade',
                'template_plural' => null,
            ],
            [
                'title' => 'Embalagem com unidades',
                'template' => 'embalagem com 1 unidade',
                'template_plural' => 'embalagem com {n} unidades',
            ],
            [
                'title' => 'Embalagem com pares',
                'template' => 'embalagem com 1 par',
                'template_plural' => 'embalagem com {n} pares',
            ],
            [
                'title' => 'Cartela com unidades',
                'template' => 'cartela com 1 unidade',
                'template_plural' => 'cartela com {n} unidades',
            ],
            [
                'title' => 'Cartela com pares',
                'template' => 'cartela com 1 par',
                'template_plural' => 'cartela com {n} pares',
            ],
        ];

        foreach ($tipos as $tipo) {
            QuantidadeTipo::create([
                'title' => $tipo['title'],
                'template' => $tipo['template'],
                'template_plural' => $tipo['template_plural'],
                'slug' => Str::slug($tipo['title']),
            ]);
        }
    }
}
