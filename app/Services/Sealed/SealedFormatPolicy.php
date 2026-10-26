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
        foreach ($format['ranges'] as $range) {
            if (strcmp($code, $range['from']) >= 0 && strcmp($code, $range['to']) <= 0) {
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

    public static function ranges(): array
    {
        return array_merge([], ...array_column(self::definitions(), 'ranges'));
    }

    public function allowedFormats(?Agribusiness $agribusiness): array
    {
        if (! $agribusiness) {
            return [];
        }
        // La relation est mémorisée pour l'opération, sans cache persistant de révocation.
        $authorized = $agribusiness->sealedFormatAuthorizations->pluck('format')->all();
        $active = array_filter(self::definitions(), fn ($format) => $format['active'] ?? true);
        return array_intersect_key($active, array_flip($authorized));
    }

    public function enabled(?Agribusiness $agribusiness, ?string $code = null): bool
    {
        foreach ($this->allowedFormats($agribusiness) as $format) {
            if ($code === null || self::matches($code, $format)) {
                return true;
            }
        }
        return false;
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
            throw ValidationException::withMessages(['code' => "Scellé {$code} : format ou plage non autorisé pour cette coopérative."]);
        }
    }

    public function assertItems($items, ?Agribusiness $agribusiness): void
    {
        $items = is_string($items) ? json_decode($items, true) : $items;
        $this->assertCodes(is_array($items) ? array_column($items, 'code') : [], $agribusiness);
    }

    public function assertRange(string $from, string $to, ?Agribusiness $agribusiness): void
    {
        if (! self::isNewFormat($from) && ! self::isNewFormat($to)) {
            return;
        }
        foreach ($this->allowedFormats($agribusiness) as $format) {
            if (! self::matches($from, $format) || ! self::matches($to, $format)
                || strcmp($from, $to) > 0
                || substr($from, 0, $format['prefix_length']) !== substr($to, 0, $format['prefix_length'])) {
                continue;
            }
            // Les plages contiguës sont fusionnées sans accepter un éventuel trou.
            $ranges = $format['ranges'];
            usort($ranges, fn ($a, $b) => strcmp($a['from'], $b['from']));
            $covered = $from;
            foreach ($ranges as $range) {
                if (strcmp($range['to'], $covered) < 0) {
                    continue;
                }
                if (strcmp($range['from'], $covered) > 0) {
                    break;
                }
                if (strcmp($range['to'], $to) >= 0) {
                    return;
                }
                $covered = self::nextCode($range['to']);
            }
        }
        throw ValidationException::withMessages(['code' => 'Plage de scellés non autorisée pour cette coopérative.']);
    }

    private static function nextCode(string $code): string
    {
        for ($i = strlen($code) - 1; $i >= 0; $i--) {
            if ($code[$i] !== '9') {
                $code[$i] = (string) ((int) $code[$i] + 1);
                return $code;
            }
            $code[$i] = '0';
        }
        return '1' . $code;
    }
}
