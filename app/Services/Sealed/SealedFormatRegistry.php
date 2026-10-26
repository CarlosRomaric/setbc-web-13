<?php

namespace App\Services\Sealed;

use App\Models\SealedFormat;

class SealedFormatRegistry
{
    private $formats;

    public function definitions(): array
    {
        if ($this->formats === null) {
            $this->formats = SealedFormat::all()->mapWithKeys(function ($format) {
                return [$format->code => $format->definition()];
            })->all();
        }

        return $this->formats;
    }

    public function forget(): void
    {
        $this->formats = null;
    }
}
