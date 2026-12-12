<?php

namespace App\View\Components;

use App\Services\CategoriaArvoreService;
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
        $this->links = app(CategoriaArvoreService::class)->menuDoSite();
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
