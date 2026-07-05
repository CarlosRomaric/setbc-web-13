<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Picqer\Barcode\BarcodeGeneratorSVG;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class QrCodeGeneratorController extends Controller
{
    /**
     * Static snapshot of the delegations table (identifier => delegation_name).
     * The leading zero on the identifier is significant: it is the first
     * segment of the 14-character sealed code.
     */
    public const DELEGATIONS = [
        '01' => 'ABENGOUROU',
        '02' => 'ABIDJAN',
        '03' => 'ABOISSO',
        '04' => 'AGBOVILLE',
        '05' => 'BONGOUANOU',
        '06' => 'DALOA',
        '07' => 'DIVO',
        '08' => 'DUEKOUE',
        '09' => 'GAGNOA',
        '10' => 'MAN',
        '11' => 'SAN-PEDRO',
        '12' => 'SOUBRE',
        '13' => 'YAMOUSSOUKRO',
    ];

    public const YEARS = ['2324', '2425', '2526'];

    /** Sealed code: identifier (2) + year (4) + zero-padded sequence (8) */
    public const SEALED_CODE_LENGTH = 14;
    public const SEALED_SEQUENCE_LENGTH = 8;

    /** Safety cap so a series cannot render thousands of codes on one page */
    public const MAX_SERIES_SIZE = 200;

    public function index(Request $request)
    {
        $mode = $request->input('mode');
        $results = [];
        $errors = null;

        if ($request->isMethod('post') && in_array($mode, ['text', 'farmer', 'sealed'], true)) {
            $validator = Validator::make($request->all(), $this->rules($mode), [], [
                'text' => 'texte',
                'farmer_code' => 'code producteur',
                'delegation' => 'délégation',
                'year' => 'campagne',
                'number' => 'numéro de scellé',
                'from' => 'numéro de début',
                'to' => 'numéro de fin',
            ]);

            $validator->after(function ($validator) use ($request, $mode) {
                if ($mode === 'sealed' && $request->input('serie_type') === 'series'
                    && $validator->errors()->isEmpty()) {
                    $from = (int) $request->input('from');
                    $to = (int) $request->input('to');
                    if ($to < $from) {
                        $validator->errors()->add('to', 'Le numéro de fin doit être supérieur ou égal au numéro de début.');
                    } elseif (($to - $from + 1) > self::MAX_SERIES_SIZE) {
                        $validator->errors()->add('to', 'La série est limitée à ' . self::MAX_SERIES_SIZE . ' scellés à la fois.');
                    }
                }
            });

            if ($validator->fails()) {
                $errors = $validator->errors();
            } else {
                $output = $request->input('output', 'qr');
                foreach ($this->buildValues($request, $mode) as $value) {
                    $results[] = [
                        'value' => $value,
                        'qr' => in_array($output, ['qr', 'both']) ? (string) QrCode::size(220)->format('svg')->generate($value) : null,
                        'barcode' => in_array($output, ['barcode', 'both']) ? $this->barcode($value) : null,
                    ];
                }
            }
        }

        return view('tools.qr-code-generator', [
            'mode' => $mode,
            'results' => $results,
            'errors' => $errors,
            'delegations' => self::DELEGATIONS,
            'years' => self::YEARS,
            'maxSeries' => self::MAX_SERIES_SIZE,
        ]);
    }

    private function rules(string $mode): array
    {
        switch ($mode) {
            case 'text':
                return ['text' => 'required|string|max:1000'];
            case 'farmer':
                return ['farmer_code' => 'required|string|max:100'];
            case 'sealed':
                $rules = [
                    'delegation' => 'required|in:' . implode(',', array_keys(self::DELEGATIONS)),
                    'year' => 'required|in:' . implode(',', self::YEARS),
                    'serie_type' => 'required|in:single,series',
                ];
                $sequenceMax = str_repeat('9', self::SEALED_SEQUENCE_LENGTH);
                if (request()->input('serie_type') === 'series') {
                    $rules['from'] = 'required|integer|min:1|max:' . $sequenceMax;
                    $rules['to'] = 'required|integer|min:1|max:' . $sequenceMax;
                } else {
                    $rules['number'] = 'required|integer|min:1|max:' . $sequenceMax;
                }
                return $rules;
        }

        return [];
    }

    /**
     * @return string[] the raw values to encode
     */
    private function buildValues(Request $request, string $mode): array
    {
        switch ($mode) {
            case 'text':
                return [$request->input('text')];
            case 'farmer':
                return [trim($request->input('farmer_code')) . ';0;0;0'];
            case 'sealed':
                if ($request->input('serie_type') === 'series') {
                    $numbers = range((int) $request->input('from'), (int) $request->input('to'));
                } else {
                    $numbers = [(int) $request->input('number')];
                }

                $prefix = $request->input('delegation') . $request->input('year');

                return array_map(function ($number) use ($prefix) {
                    return $prefix . str_pad($number, self::SEALED_SEQUENCE_LENGTH, '0', STR_PAD_LEFT);
                }, $numbers);
        }

        return [];
    }

    private function barcode(string $value): string
    {
        $generator = new BarcodeGeneratorSVG();

        return $generator->getBarcode($value, BarcodeGeneratorSVG::TYPE_CODE_128, 2, 60);
    }
}
