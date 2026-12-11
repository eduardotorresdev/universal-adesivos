<?php

namespace App\View\Components;

use App\Models\Banner;
use Illuminate\View\Component;

class Banners extends Component
{
    public $banners;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->banners = Banner::ativo()->get();
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.banners');
    }
}
