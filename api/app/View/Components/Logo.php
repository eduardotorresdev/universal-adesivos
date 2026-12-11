<?php

namespace App\View\Components;

use Illuminate\View\Component;

class Logo extends Component
{
    public $className;

    public $rounded;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct($className = '', $rounded = true)
    {
        $this->className = $className;
        $this->rounded = $rounded;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.logo');
    }
}
