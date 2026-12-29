<?php

namespace App\View\Components;

use Illuminate\View\Component;

class Header extends Component
{
    public $dark;

    public $condensed;

    public $semLink;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct(
        $dark = false,
        $condensed = false,
        $semLink = false
    ) {
        $this->dark = $dark;
        $this->condensed = $condensed;
        $this->semLink = $semLink;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.header');
    }
}
