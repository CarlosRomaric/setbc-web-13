<?php

namespace Setbc\QrCode;

use Laravel\Nova\Fields\Field;

class QrCode extends Field
{
    /**
     * The field's component.
     *
     * @var string
     */
    public $component = 'qr-code';

    public function value($value)
    {
        return $this->withMeta(['value' => $value]);
    }

}
