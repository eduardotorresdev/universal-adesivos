<?php

namespace App\View\Components;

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
        $this->categorias = app(CategoriaArvoreService::class)->vitrineDoSite(Auth::user());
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
