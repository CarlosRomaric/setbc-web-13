<?php

namespace Tests\Feature\Purchase;

use App\Models\Purchase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'INFOBULLE DE LA COLONNE « ÉTAT »
 * ============================================================================
 *
 * Le badge dit en trois mots où en est l'argent ; le détail, lui, explique quoi
 * faire. Il est porté par une infobulle dessinée, et non par l'infobulle native
 * du navigateur — trop lente à apparaître et impossible à mettre en forme.
 *
 * Trois choses cassent en silence, d'où ces tests :
 *
 *  1. LE SCRIPT ÉMIS AUTANT DE FOIS QU'IL Y A DE LIGNES. La vue est rendue une
 *     fois par cellule ; sans @once, une page de vingt-cinq achats embarquerait
 *     vingt-cinq copies du même script, et autant de jeux d'écouteurs sur le
 *     document. Rien ne planterait — l'infobulle s'ouvrirait juste vingt-cinq
 *     fois par survol.
 *
 *  2. LA BULLE DÉCOUPÉE PAR LE TABLEAU. Le conteneur porte « overflow-x-auto »
 *     ET « overflow-hidden ». Une bulle en « position: absolute » y serait
 *     rognée, et seulement en bout de ligne ou en bas de page — jamais là où on
 *     regarde. « position: fixed » est la seule réponse.
 *
 *  3. LE DÉTAIL PERDU. Le texte vient du modèle et voyage par des attributs de
 *     données ; s'ils disparaissent, le badge reste beau et ne dit plus rien.
 */
class PurchaseEtatTooltipTest extends TestCase
{
    /** Un achat dont le versement a échoué : le cas que la colonne existe pour montrer. */
    private function achatNonRecu(): Purchase
    {
        $achat = new Purchase();
        $achat->gateway = Purchase::GATEWAY_MOBILE_MONEY;
        $achat->etat_versement = 'PAYOUT_FAILED';
        $achat->status = 'PAYE';

        return $achat;
    }

    public function test_le_badge_porte_le_detail_et_le_ton_pour_l_infobulle(): void
    {
        $achat = $this->achatNonRecu();
        $attendu = $achat->etatVersement();

        $html = view('backend.purchase.etat', ['row' => $achat])->render();

        $this->assertStringContainsString('data-etat-libelle="' . $attendu['libelle'] . '"', $html);
        $this->assertStringContainsString('data-etat-ton="alerte"', $html);
        $this->assertStringContainsString('data-etat-detail=', $html);
        // Fragment sans apostrophe : Blade échappe « n'est » en « n&#039;est ».
        $this->assertStringContainsString(
            'pas arrive sur le telephone',
            $html,
            'Le détail doit voyager jusque dans le HTML, sinon la bulle est vide.'
        );
    }

    /**
     * Le « title » natif reste : c'est le repli quand le JavaScript n'a pas
     * tourné. Le script le met de côté pendant le survol pour que les deux
     * infobulles ne se superposent pas.
     */
    public function test_le_badge_garde_un_repli_sans_javascript_et_reste_accessible(): void
    {
        $html = view('backend.purchase.etat', ['row' => $this->achatNonRecu()])->render();

        $this->assertStringContainsString('title=', $html, 'Sans JS, le détail doit rester lisible.');
        $this->assertStringContainsString('tabindex="0"', $html, "L'infobulle doit s'ouvrir aussi au clavier.");
        $this->assertStringContainsString('aria-label=', $html);
    }

    /** La cellule elle-même ne contient aucun script : il part dans la pile. */
    public function test_la_cellule_n_embarque_pas_le_script(): void
    {
        $html = view('backend.purchase.etat', ['row' => $this->achatNonRecu()])->render();

        $this->assertStringNotContainsString('<script', $html);
    }

    /**
     * ⚠️ LE TEST QUI COMPTE.
     *
     * On simule une page de vingt-cinq lignes. « incrementRender() » place le
     * rendu À L'INTÉRIEUR d'un rendu parent, comme dans la vraie page : sans
     * cela, Blade considère chaque vue comme terminée et VIDE les piles entre
     * deux appels — le test passerait alors pour de mauvaises raisons.
     */
    public function test_le_script_n_est_emis_qu_une_fois_par_page(): void
    {
        $factory = View::getFacadeRoot();
        $factory->flushState();
        $factory->incrementRender();

        try {
            for ($i = 0; $i < 25; $i++) {
                view('backend.purchase.etat', ['row' => $this->achatNonRecu()])->render();
            }

            $pile = $factory->yieldPushContent('scripts');
        } finally {
            $factory->decrementRender();
            $factory->flushState();
        }

        $this->assertSame(
            1,
            substr_count($pile, '<script>'),
            'Vingt-cinq cellules ne doivent poser QU’UN script : @once est la seule chose qui le garantit.'
        );

        $this->assertStringContainsString(
            'position:fixed',
            $pile,
            "La bulle doit être en « fixed » : le tableau porte overflow-hidden et rognerait une bulle « absolute »."
        );
    }
}
