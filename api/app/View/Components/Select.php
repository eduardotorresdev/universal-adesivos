<?php

namespace App\View\Components;

use Illuminate\View\Component;

class Select extends Component
{
    public $name;

    public $inline;

    public $label;

    public $vModel;

    public $className;

    public $validators;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct(
        $name,
        $inline = false,
        $vModel = null,
        $label = null,
        $className = '',
        $validators = [],
    ) {
        if ($inline) {
            $className .= ' select--inline';
        }

        $this->name = $name;
        $this->label = $label;
        $this->vModel = $vModel;
        $this->className = $className;
        $this->validators = $validators;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.select');
    }
}
