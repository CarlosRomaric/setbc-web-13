<?php

namespace Tests\Unit\Utilities;

use Tests\TestCase;

/**
 * ============================================================================
 *  MISE EN FORME D'UN NUMÉRO DE TÉLÉPHONE
 * ============================================================================
 *
 * format_phone() rend un numéro lisible à l'écran, groupé par paires — la façon
 * dont un numéro ivoirien se lit et se dicte : 0576919999 -> « 05 76 91 99 99 ».
 *
 * ⚠️ Un numéro qui ne fait pas 10 chiffres est rendu TEL QUEL. Le découper quand
 * même laisserait croire à l'utilisateur qu'il tient un numéro valide alors que
 * la donnée est incomplète ou abîmée.
 */
class FormatPhoneTest extends TestCase
{
    /** Le cas courant : 10 chiffres groupés par paires. */
    public function test_un_numero_de_dix_chiffres_est_groupe_par_paires(): void
    {
        $this->assertSame('05 76 91 99 99', format_phone('0576919999'));
    }

    /** Un numéro déjà espacé est normalisé, pas doublement espacé. */
    public function test_un_numero_deja_espace_est_normalise(): void
    {
        $this->assertSame('05 76 91 99 99', format_phone('05 76 91 99 99'));
    }

    /** L'indicatif pays est écarté : on ne garde que les 10 derniers chiffres. */
    public function test_l_indicatif_pays_est_ecarte(): void
    {
        $this->assertSame('05 76 91 99 99', format_phone('+225 05 76 91 99 99'));
        $this->assertSame('05 76 91 99 99', format_phone('2250576919999'));
    }

    /** Les séparateurs de saisie (points, tirets) ne gênent pas. */
    public function test_les_separateurs_de_saisie_sont_ignores(): void
    {
        $this->assertSame('05 76 91 99 99', format_phone('05-76.91-99.99'));
    }

    /** Un numéro incomplet est rendu tel quel, jamais découpé à tort. */
    public function test_un_numero_incomplet_est_rendu_tel_quel(): void
    {
        $this->assertSame('0576', format_phone('0576'));
    }

    /** Une valeur vide ou nulle ne déclenche pas d'erreur. */
    public function test_une_valeur_vide_ne_casse_pas(): void
    {
        $this->assertSame('', format_phone(''));
        $this->assertSame('', format_phone(null));
    }
}
