<?php

namespace App\View\Components;

use Illuminate\View\Component;

class Button extends Component
{
    public $type;

    public $className;

    public $style;

    public $disabled;

    public $link;

    public $onClick;

    public $class;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct(
        $type = 'button',
        $className = '',
        $style = 'primary',
        $link = null,
        $disabled = false,
        $onClick = null,
        $class = null
    ) {
        $this->type = $type;
        $this->className = $className;
        $this->style = $style;
        $this->link = $link;
        $this->disabled = $disabled;
        $this->onClick = $onClick;
        $this->class = $class;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.button');
    }
}
