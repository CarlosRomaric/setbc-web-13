<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class CustomModal extends Component
{

    public $formAction = false;

    public $headerClasses;

    public $contentClasses;

    public $footerClasses;

    /**
     * Create a new component instance.
     *
     * @param $formAction
     * @param $headerClasses
     * @param $contentClasses
     * @param $footerClasses
     */
    public function __construct($formAction, $headerClasses, $contentClasses, $footerClasses)
    {
        $this->formAction = $formAction;
        $this->headerClasses = $headerClasses;
        $this->contentClasses = $contentClasses;
        $this->footerClasses = $footerClasses;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return View|Closure|string
     */
    public function render()
    {
        return view('components.custom-modal');
    }
}
