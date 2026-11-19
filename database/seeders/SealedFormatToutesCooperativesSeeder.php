<?php

namespace Database\Seeders;

use App\Models\SealedFormat;
use App\Services\Sealed\SealedFormatPolicy;
use App\Services\Sealed\SealedFormatRegistry;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 *  RÈGLE DE SCELLÉS À 11 CHIFFRES (2023 → 2026), POUR TOUTES LES COOPÉRATIVES
 * ============================================================================
 *
 *   AA 01 SSSSSSS   AA = 23, 24, 25 ou 26 ; 01 = pays ;
 *                   SSSSSSS = séquence de 0000001 à 2000000.
 *
 * La règle est globale (applies_to_all) : aucune habilitation par coopérative,
 * et les coopératives créées plus tard en bénéficient aussi.
 *
 * Idempotent : se repère par son code. Relancé, il remet la regex, la longueur,
 * la portée et la réactive si elle avait été supprimée depuis l'écran.
 *
 *   php artisan db:seed --class=SealedFormatToutesCooperativesSeeder --force
 *
 * ⚠️ Nécessite la migration 2026_11_12_120000 (colonne applies_to_all).
 */
class SealedFormatToutesCooperativesSeeder extends Seeder
{
    public const CODE = 'scelles_11_chiffres_2023_2026';
    public const REGEX = '^(?:23|24|25|26)01(?!0000000)(?:[01][0-9]{6}|2000000)$';
    public const LENGTH = 11;

    /** Codes témoins vérifiés avant toute écriture : [code => accepté ?]. */
    private const TEMOINS = [
        '23010000001' => true,
        '24011999999' => true,
        '26012000000' => true,
        '22010000001' => false, // année hors plage
        '23020000001' => false, // pays
        '23010000000' => false, // séquence nulle
        '23012000001' => false, // au-delà de 2 000 000
        '2301000001'  => false, // 10 chiffres
    ];

    public function run()
    {
        $definition = ['length' => self::LENGTH, 'regex' => self::REGEX];

        foreach (self::TEMOINS as $code => $attendu) {
            if (SealedFormatPolicy::matches((string) $code, $definition) !== $attendu) {
                throw new \RuntimeException("Regex incohérente sur le code témoin {$code} : rien n'a été écrit.");
            }
        }

        $format = SealedFormat::updateOrCreate(
            ['code' => self::CODE],
            [
                'name' => 'Scellés 11 chiffres (2023 à 2026)',
                'regex' => self::REGEX,
                'length' => self::LENGTH,
                'applies_to_all' => true,
                'is_active' => true,
            ]
        );

        app(SealedFormatRegistry::class)->forget();

        $this->command->info(sprintf(
            'Règle %s %s : %s, %d chiffres, toutes les coopératives.',
            $format->code,
            $format->wasRecentlyCreated ? 'créée' : 'mise à jour',
            self::REGEX,
            self::LENGTH
        ));
    }
}
