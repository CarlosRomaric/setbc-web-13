<?php

namespace Tests\Feature\Dashboard;

use App\Http\Controllers\Admin\DashboardController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'INDICATEUR D'ATTENTE DES CARTES DU TABLEAU DE BORD
 * ============================================================================
 *
 * Les cartes affichaient « Chargement en cours... » le temps que stats.js aille
 * chercher leurs valeurs. Elles affichent désormais un disque qui tourne.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE ÇA RÉPARE, AU-DELÀ DE L'APPARENCE
 * ----------------------------------------------------------------------------
 *
 * Le texte était bien plus large qu'un nombre. Dans les cartes étroites il
 * passait sur deux ou trois lignes et débordait, et il faisait sauter la mise en
 * page à l'instant où la valeur le remplaçait. Un disque d'un cadratin occupe
 * toujours la même place.
 *
 * ----------------------------------------------------------------------------
 *  LE PIÈGE QUE CE FICHIER SURVEILLE VRAIMENT
 * ----------------------------------------------------------------------------
 *
 * ⚠️ Tailwind est PURGÉ dans ce projet : une classe absente des gabarits au
 * moment de la compilation n'existe pas dans public/css/app.css. Un indicateur
 * sans style n'est pas un indicateur dégradé, c'est un ESPACE VIDE — la carte
 * paraît figée, et rien dans le code ne le laisse deviner.
 *
 * Le style est donc écrit à la main, et servi depuis la MISE EN PAGE et non
 * depuis le tableau de bord : stats.js est aussi chargé par
 * backend/agribusiness/show et backend/purchase/index. Posé dans le seul
 * tableau de bord, il aurait laissé ces deux écrans avec des trous.
 */
class IndicateurChargementTest extends TestCase
{
    use DatabaseTransactions;

    /** Le tableau de bord rendu pour un profil national. */
    private function tableauDeBord(): string
    {
        $this->actingAs(User::factory()->create(['type' => 'CONSEIL']));

        return view('backend.dashboard.index', [
            'data' => app(DashboardController::class)->formatData(),
        ])->render();
    }

    /** public/js/stats.js, tel qu'il est servi au navigateur. */
    private function script(): string
    {
        return file_get_contents(public_path('js/stats.js'));
    }

    /** Plus aucune carte n'annonce l'attente par du texte. */
    public function test_le_texte_chargement_en_cours_a_disparu_des_cartes(): void
    {
        $rendu = $this->tableauDeBord();

        // On retire d'abord les textes destinés aux lecteurs d'écran : eux
        // DOIVENT rester, un disque qui tourne ne dit rien à qui ne voit pas
        // l'écran. Sans ce nettoyage, ce test serait rouge à tort.
        $visible = preg_replace('/<span class="sr-only">.*?<\/span>/u', '', $rendu);

        // Le commentaire du gabarit cite l'ancien texte pour expliquer le
        // changement : on ne cherche donc pas le mot, mais le texte affiché.
        $visible = preg_replace('/\{\{--.*?--\}\}/us', '', $visible);

        $this->assertStringNotContainsString(
            'Chargement en cours...',
            $visible,
            "Une carte affiche encore le texte d'attente : dans une carte étroite il "
            . "déborde, et il déplace la mise en page quand la valeur le remplace."
        );
    }

    /** Le style de l'indicateur est bien servi avec la page. */
    public function test_le_style_de_l_indicateur_accompagne_la_page(): void
    {
        // ⚠️ L'assertion qui compte le plus de ce fichier. Sans la règle CSS,
        // le balisage est là, les tests de présence passent, et l'utilisateur
        // ne voit RIEN tourner.
        $this->assertStringContainsString(
            '.spinner-chargement',
            $this->tableauDeBord(),
            "La règle CSS de l'indicateur n'accompagne plus la page : le disque ne "
            . "s'affichera pas et les cartes paraîtront vides pendant le chargement."
        );
    }

    /** L'animation elle-même doit exister. */
    public function test_l_indicateur_tourne_vraiment(): void
    {
        $rendu = $this->tableauDeBord();

        $this->assertStringContainsString('@keyframes spinner-chargement', $rendu);

        // Une rotation permanente gêne les personnes sensibles au mouvement.
        $this->assertStringContainsString(
            'prefers-reduced-motion',
            $rendu,
            "L'animation ne prévoit rien pour les personnes qui demandent moins de mouvement."
        );
    }

    /**
     * stats.js réécrit l'attente AVANT chaque appel : il doit poser l'indicateur.
     *
     * C'est le point qui a failli être manqué. Changer le gabarit ne suffisait
     * pas : le script remettait son propre texte par-dessus, à vingt-six
     * endroits, et le changement aurait été invisible à l'écran tout en
     * paraissant complet dans le code.
     */
    public function test_le_script_pose_l_indicateur_et_non_du_texte(): void
    {
        $script = $this->script();

        $this->assertStringContainsString(
            'function marqueurChargement',
            $script,
            "Le script ne dispose plus du marqueur : les cartes retomberont sur du texte."
        );

        // On vise les ÉCRITURES, pas les commentaires : ceux-ci citent l'ancien
        // texte pour expliquer le changement, et doivent pouvoir le faire.
        $this->assertSame(
            0,
            preg_match_all('/\.html\(\s*[\'"][^\'"]*Charg(?:e|)ment/i', $script),
            "stats.js écrit encore un texte d'attente dans une carte : il écrasera "
            . "l'indicateur posé par le gabarit, et le changement sera invisible à l'écran."
        );
    }
}
