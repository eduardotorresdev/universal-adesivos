<?php

namespace App\View\Components;

use Illuminate\View\Component;

class Modal extends Component
{
    public $show;

    public $className;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct($show = false, $className = '')
    {
        $this->show = $show;
        $this->className = $className;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.modal');
    }
}
