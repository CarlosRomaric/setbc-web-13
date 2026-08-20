<?php

namespace App\Support;

/**
 * ============================================================================
 *  QUELLE TAILLE DE FICHIER PASSE VRAIMENT ?
 * ============================================================================
 *
 * ⚠️ LE DÉFAUT QUE CETTE CLASSE CORRIGE, ET IL A ÉTÉ RENCONTRÉ POUR DE VRAI.
 *
 * L'écran des guides annonçait « 10 Mo au maximum » (le réglage de l'application
 * à ce moment-là ; il est depuis à 5 Mo). Mais le PHP qui sert le site était plafonné
 * à `upload_max_filesize = 2M`. Un PDF de 3 Mo était donc jeté par PHP LUI-MÊME,
 * avant que Livewire ou la validation ne voient quoi que ce soit : la propriété
 * du composant restait vide, et le formulaire répondait « Choisissez le fichier
 * PDF à déposer ». Un message qui accuse l'utilisateur de ne pas avoir choisi le
 * fichier qu'il vient de choisir — le pire des deux mondes : ni la vraie cause,
 * ni une piste.
 *
 * TROIS PLAFONDS SE SUPERPOSENT, et c'est le PLUS BAS qui décide :
 *
 *   1. PHP          upload_max_filesize et post_max_size (php.ini du serveur)
 *   2. Livewire     ses propres règles pour le fichier temporaire (12 Mo par défaut)
 *   3. l'application  config/setbc.php
 *
 * Les deux premiers ne dépendent pas de nous et changent d'un environnement à
 * l'autre. D'où cette classe : on annonce à l'utilisateur la limite RÉELLE, pas
 * celle qu'on aurait souhaitée.
 *
 * ⚠️ CALCULÉ À L'EXÉCUTION, JAMAIS MIS EN CONFIG. « php artisan config:cache »
 * s'exécute en ligne de commande, où php.ini n'est PAS le même que celui de
 * php-fpm. Figer ces valeurs dans la config graverait donc les limites de la CLI
 * dans une application servie par FPM — un mensonge de plus, et plus difficile à
 * repérer que le premier.
 */
class UploadLimit
{
    /**
     * La taille maximale réellement acceptée, en kilo-octets.
     *
     * @param int $wanted la limite souhaitée par l'application (en Ko)
     */
    public static function maxKilobytes(int $wanted): int
    {
        $limits = array_filter([
            $wanted,
            self::livewireMaxKilobytes(),
            self::iniKilobytes('upload_max_filesize'),
            // post_max_size borne la requête ENTIÈRE (fichier + champs du
            // formulaire). Un fichier pile à cette taille ne passerait donc pas
            // non plus ; on la prend telle quelle, la marge des quelques champs
            // texte est négligeable devant un PDF.
            self::iniKilobytes('post_max_size'),
        ]);

        return empty($limits) ? $wanted : (int) min($limits);
    }

    /** La même chose, en méga-octets, pour l'afficher (« 2 Mo »). */
    public static function maxMegabytes(int $wantedKilobytes): float
    {
        return round(self::maxKilobytes($wantedKilobytes) / 1024, 1);
    }

    /**
     * La limite de l'application est-elle bridée par le serveur ?
     *
     * Sert à afficher un avertissement à l'administrateur : si la réponse est
     * oui, c'est le php.ini qu'il faut relever, pas le fichier .env — et il n'y
     * a aucun moyen de le deviner depuis l'écran.
     */
    public static function isCappedByServer(int $wanted): bool
    {
        return self::maxKilobytes($wanted) < $wanted;
    }

    /**
     * La limite que Livewire applique à ses fichiers TEMPORAIRES.
     *
     * Elle s'applique AVANT nos propres règles : un fichier qui la dépasse
     * n'arrive jamais jusqu'à la validation du formulaire. Par défaut 12 Mo,
     * surchargeable dans config/livewire.php.
     */
    private static function livewireMaxKilobytes(): ?int
    {
        $rules = config('livewire.temporary_file_upload.rules');

        // Non configuré : Livewire applique sa valeur par défaut.
        if (empty($rules)) {
            return 12288;
        }

        foreach ((array) $rules as $rule) {
            if (is_string($rule) && preg_match('/^max:(\d+)$/', $rule, $matches)) {
                return (int) $matches[1];
            }
        }

        return null;
    }

    /**
     * Un réglage php.ini exprimé en abrégé (« 2M », « 512K », « 1G »), converti
     * en kilo-octets. Renvoie null quand le réglage est absent ou illimité (0).
     */
    private static function iniKilobytes(string $directive): ?int
    {
        $raw = trim((string) ini_get($directive));

        if ($raw === '') {
            return null;
        }

        $unit = strtolower(substr($raw, -1));
        $value = (float) $raw;

        // « 0 » signifie « pas de limite » pour post_max_size.
        if ($value <= 0) {
            return null;
        }

        switch ($unit) {
            case 'g':
                return (int) ($value * 1024 * 1024);
            case 'm':
                return (int) ($value * 1024);
            case 'k':
                return (int) $value;
            default:
                // Une valeur en octets, sans suffixe.
                return (int) ($value / 1024);
        }
    }
}
