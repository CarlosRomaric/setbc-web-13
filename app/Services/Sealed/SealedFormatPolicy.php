<?php

namespace App\Services\Sealed;

use App\Models\Agribusiness;
use Illuminate\Validation\ValidationException;

class SealedFormatPolicy
{
    public static function definitions(): array
    {
        return array_replace(config('sealed-formats', []), app(SealedFormatRegistry::class)->definitions());
    }

    public static function isNewFormat(string $code): bool
    {
        foreach (self::definitions() as $format) {
            if (strlen($code) === $format['length']) {
                return true;
            }
        }
        return false;
    }

    public static function matches(string $code, array $format): bool
    {
        if (strlen($code) !== $format['length'] || ! ctype_digit($code)
            || @preg_match(self::pattern($format['regex']), $code) !== 1) {
            return false;
        }
        return true;
    }

    public static function allowsCode(string $code, array $formats): bool
    {
        foreach ($formats as $format) {
            if (($format['active'] ?? true) && self::matches($code, $format)) {
                return true;
            }
        }
        return false;
    }

    public static function pattern(string $regex): string
    {
        return '~(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=1000)\\A(?:' . str_replace('~', '\\~', $regex) . ')\\z~D';
    }

    public static function isValid(string $code): bool
    {
        foreach (self::definitions() as $format) {
            if (self::matches($code, $format)) {
                return true;
            }
        }
        return false;
    }

    public function allowedFormats(?Agribusiness $agribusiness): array
    {
        if (! $agribusiness) {
            return [];
        }
        // La relation est mémorisée pour l'opération, sans cache persistant de révocation.
        $authorized = array_flip($agribusiness->sealedFormatAuthorizations->pluck('format')->all());
        $allowed = [];
        foreach (self::definitions() as $code => $format) {
            // Une règle « toutes les coopératives » n'a pas besoin d'habilitation ; désactivée, elle n'ouvre rien.
            if (($format['active'] ?? true) && (($format['all'] ?? false) || isset($authorized[$code]))) {
                unset($format['all']);
                $allowed[$code] = $format;
            }
        }
        return $allowed;
    }

    public function enabled(?Agribusiness $agribusiness, ?string $code = null): bool
    {
        $formats = $this->allowedFormats($agribusiness);
        return $code === null ? ! empty($formats) : self::allowsCode($code, $formats);
    }

    public function assertCodes(array $codes, ?Agribusiness $agribusiness): void
    {
        $allowed = null;
        foreach ($codes as $code) {
            $code = (string) $code;
            if (! self::isNewFormat($code)) {
                continue;
            }
            $allowed = $allowed ?? $this->allowedFormats($agribusiness);
            foreach ($allowed as $format) {
                if (self::matches($code, $format)) {
                    continue 2;
                }
            }
            throw ValidationException::withMessages(['code' => "Scellé {$code} : format non autorisé pour cette coopérative."]);
        }
    }

    public function assertItems($items, ?Agribusiness $agribusiness): void
    {
        $items = is_string($items) ? json_decode($items, true) : $items;
        $this->assertCodes(is_array($items) ? array_column($items, 'code') : [], $agribusiness);
    }

    public function assertRange(string $from, string $to, ?Agribusiness $agribusiness): void
    {
        if (self::isNewFormat($from) || self::isNewFormat($to)) {
            throw ValidationException::withMessages(['code' => 'Ce format est géré par regex. Sélectionnez les coopératives habilitées dans les règles des scellés.']);
        }
    }
}
