<?php

namespace App\View\Components;

use App\Models\Categoria;
use App\Services\CategoriaArvoreService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;

class Categorias extends Component
{
    public $categorias;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->categorias = Categoria::with(['Produto' => function ($query) {
            $query->has('Fotos');
        }, 'Produto.Fotos'])
            ->ativo()
            // Migrada (ADR 0022): a vitrine é o tipo de 1º nível (marca/modelo vêm da árvore); antes, só as folhas.
            ->when(
                app(CategoriaArvoreService::class)->estado(CategoriaArvoreService::ESTADO_MIGRADA),
                fn ($q) => $q->whereNull('parent_id'),
                fn ($q) => $q->vitrine(),
            )
            ->visivelPara(Auth::user())
            ->get();
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.categorias');
    }
}
