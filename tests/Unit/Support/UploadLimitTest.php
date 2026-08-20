<?php

namespace Tests\Unit\Support;

use App\Support\UploadLimit;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA TAILLE DE FICHIER RÉELLEMENT ACCEPTÉE
 * ============================================================================
 *
 * ⚠️ CE QUE CETTE CLASSE RÉPARE, ET ÇA S'EST PRODUIT POUR DE VRAI.
 *
 * L'écran des guides annonçait « 10 Mo au maximum », d'après le réglage de
 * l'application. Le PHP qui sert le site, lui, était plafonné à 2 Mo
 * (upload_max_filesize). Un PDF de 3 Mo était donc jeté par PHP AVANT que
 * Livewire ou la validation ne voient quoi que ce soit, et le formulaire
 * répondait « Choisissez le fichier PDF à déposer » — en accusant l'utilisateur
 * de ne pas avoir choisi le fichier qu'il venait de choisir.
 *
 * Trois plafonds se superposent (l'application, Livewire, PHP) et c'est le PLUS
 * BAS qui décide. Ces tests vérifient qu'on annonce bien celui-là.
 *
 * ⚠️ ON NE PEUT PAS CHANGER upload_max_filesize DEPUIS UN TEST : c'est un
 * réglage PHP_INI_SYSTEM, ini_set() n'a aucun effet dessus. On teste donc ce
 * qu'on peut vraiment piloter — la limite de Livewire, celle de l'application,
 * et la RÈGLE de sélection (le minimum l'emporte), qui est la logique portée par
 * la classe. La lecture du php.ini, elle, est un simple ini_get.
 */
class UploadLimitTest extends TestCase
{
    /** La limite Livewire par défaut quand rien n'est configuré : 12 Mo. */
    private const LIVEWIRE_DEFAUT_KO = 12288;

    protected function setUp(): void
    {
        parent::setUp();

        // On repart de la configuration par défaut de Livewire à chaque test.
        config(['livewire.temporary_file_upload.rules' => null]);
    }

    /** La limite imposée par le php.ini de la machine qui exécute les tests. */
    private function plafondPhpKo(): int
    {
        // On la déduit de la classe elle-même, avec une demande volontairement
        // énorme : ce qui revient est forcément le plafond serveur.
        return UploadLimit::maxKilobytes(PHP_INT_MAX);
    }

    // ------------------------------------------------------------------------
    // LA RÈGLE : LE PLUS BAS L'EMPORTE
    // ------------------------------------------------------------------------

    /**
     * Une demande modeste passe telle quelle : rien ne la bride. C'est le cas
     * normal, et il doit le rester — une classe qui rabaisserait tout serait
     * pire que pas de classe du tout.
     */
    public function test_une_demande_sous_tous_les_plafonds_passe_telle_quelle(): void
    {
        // 100 Ko : sous le plafond PHP le plus serré qu'on rencontre en pratique.
        $this->assertSame(100, UploadLimit::maxKilobytes(100));
        $this->assertFalse(UploadLimit::isCappedByServer(100));
    }

    /**
     * ⚠️ LE TEST QUI PORTE TOUT. Une demande démesurée est ramenée au plafond
     * réel — c'est exactement le scénario rencontré : l'application voulait
     * 10 Mo, le serveur en donnait 2.
     */
    public function test_une_demande_demesuree_est_ramenee_au_plafond_reel(): void
    {
        $demande = 1024 * 1024; // 1 Go, que personne n'accordera
        $reel = UploadLimit::maxKilobytes($demande);

        $this->assertLessThan($demande, $reel);
        $this->assertGreaterThan(0, $reel);
        $this->assertTrue(UploadLimit::isCappedByServer($demande));
    }

    /**
     * La limite de LIVEWIRE compte aussi, et elle s'applique avant nos propres
     * règles : un fichier qui la dépasse n'atteint jamais la validation du
     * formulaire. L'oublier ferait annoncer une taille qu'on n'accepte pas.
     */
    public function test_la_limite_de_livewire_est_prise_en_compte(): void
    {
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:2048']]);

        // On demande beaucoup plus que les 2 Mo autorisés par Livewire.
        $reel = UploadLimit::maxKilobytes(self::LIVEWIRE_DEFAUT_KO);

        $this->assertLessThanOrEqual(2048, $reel);
    }

    /**
     * Livewire non configuré = sa valeur par défaut, 12 Mo. Si la classe
     * répondait « aucune limite » dans ce cas, elle annoncerait une taille que
     * Livewire refuserait ensuite — le défaut d'origine, déplacé d'un cran.
     */
    public function test_livewire_non_configure_applique_bien_sa_valeur_par_defaut(): void
    {
        $plafondPhp = $this->plafondPhpKo();

        // Le plafond global ne peut pas dépasser celui de Livewire.
        $this->assertLessThanOrEqual(self::LIVEWIRE_DEFAUT_KO, $plafondPhp);
    }

    // ------------------------------------------------------------------------
    // L'AFFICHAGE
    // ------------------------------------------------------------------------

    /**
     * C'est cette valeur que l'utilisateur lit dans le formulaire. Elle doit
     * correspondre à la limite réelle, sinon on retombe précisément dans le
     * défaut d'origine : une promesse que le serveur ne tient pas.
     */
    public function test_les_megaoctets_affiches_correspondent_a_la_limite_reelle(): void
    {
        $reelKo = UploadLimit::maxKilobytes(4096);

        $this->assertSame(
            round($reelKo / 1024, 1),
            UploadLimit::maxMegabytes(4096)
        );
    }
}
