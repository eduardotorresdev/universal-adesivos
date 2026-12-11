<?php

namespace App\View\Components;

use Illuminate\View\Component;

class TextInput extends Component
{
    public $className;

    public $name;

    public $label;

    public $type;

    public $vModel;

    public $placeholder;

    public $autoComplete;

    public $helperText;

    public $errorMessage;

    public $classNameInput;

    public $maxlength;

    public $disabled;

    public $validators;

    public $value;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct(
        $name,
        $className = '',
        $type = 'text',
        $autoComplete = 'off',
        $vModel = null,
        $helperText = null,
        $value = null,
        $classNameInput = null,
        $errorMessage = null,
        $maxlength = null,
        $label = '',
        $placeholder = '',
        $disabled = false,
        $validators = []
    ) {
        $this->className = $className;
        $this->name = $name;
        $this->label = $label;
        $this->type = $type;
        $this->placeholder = $placeholder;
        $this->autoComplete = $autoComplete;
        $this->vModel = $vModel;
        $this->disabled = $disabled;
        $this->value = $value;
        $this->maxlength = $maxlength;
        $this->helperText = $helperText;
        $this->classNameInput = $classNameInput;
        $this->errorMessage = $errorMessage;
        $this->validators = $validators;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|\Closure|string
     */
    public function render()
    {
        return view('components.text-input');
    }
}
