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
                // Une règle supprimée réserve toujours son format et ne doit pas réactiver la configuration initiale.
                return [$format->code => $format->definition()
                    + ($format->is_active ? [] : ['active' => false])
                    + ($format->applies_to_all ? ['all' => true] : [])];
            })->all();
        }

        return $this->formats;
    }

    public function forget(): void
    {
        $this->formats = null;
    }
}
