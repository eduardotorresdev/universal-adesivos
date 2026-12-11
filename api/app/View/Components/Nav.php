<?php

namespace App\View\Components;

use App\Models\Categoria;
use Illuminate\View\Component;

class Nav extends Component
{
    public $links;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->links = Categoria::ativo()->vitrine()->orderBy('title', 'asc')->get();
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.nav');
    }
}
