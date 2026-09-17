<?php

namespace Tests\Feature\Dashboard;

use App\Http\Controllers\Admin\DashboardController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA CARTE « MONTANTS RÉGLÉS » DU TABLEAU DE BORD
 * ============================================================================
 *
 * Espèces, Push et dépôt occupaient trois cartes alignées. Elles tiennent
 * désormais dans une seule, disposée comme la carte « Coopératives » : un
 * intitulé, puis une ligne par montant.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE TEST PROTÈGE VRAIMENT
 * ----------------------------------------------------------------------------
 *
 * Pas l'apparence — un test PHP ne voit pas une mise en page. Il protège le
 * CONTRAT avec public/js/stats.js.
 *
 * Ces trois montants ne sont pas rendus par le serveur : le gabarit pose des
 * emplacements vides, portant des noms de classes précis, et le JavaScript les
 * remplit ensuite par appels AJAX. Renommer une de ces classes en réorganisant
 * la carte laisserait le montant bloqué sur « Chargement... » — sans erreur PHP,
 * sans erreur JS, sans rien dans les journaux. Le tableau de bord aurait l'air
 * de fonctionner, il afficherait simplement un champ qui ne se remplit jamais.
 *
 * C'est exactement le genre de panne qu'aucun test d'apparence ne rattrape et
 * qu'un test de présence rattrape en une seconde.
 */
class MontantsReglesCarteTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Les six emplacements que le JavaScript vient remplir.
     *
     * Trois montants, et pour chacun deux emplacements : le message d'attente,
     * masqué dès que la valeur arrive, et le conteneur du montant lui-même.
     *
     * @return array<string, array<int, string>>
     */
    public function ancresAttendues(): array
    {
        return [
            'espèces — attente' => ['loading-messages-amount-paid-cash'],
            'espèces — montant' => ['result-container-amount-paid-cash'],
            'push — attente' => ['loading-messages-amount-paid-card'],
            'push — montant' => ['result-container-amount-paid-card'],
            'dépôt — attente' => ['loading-message-unpaid-depot-vente-amount'],
            'dépôt — montant' => ['result-container-unpaid-depot-vente-amount'],
        ];
    }

    /**
     * Le tableau de bord rendu pour un profil national.
     *
     * Le rendu passe par le vrai contrôleur : la vue lit auth()->user() et une
     * poignée de clés de données qu'il serait vain de deviner à la main.
     *
     * On ne passe pas par la route : elle impose une redirection éventuelle vers
     * le changement de mot de passe, et surtout un sleep(1) dont ce test n'a que
     * faire — sept cas, sept secondes perdues.
     */
    private function tableauDeBord(): string
    {
        // CONSEIL : le profil national qui voit ces montants. Le gabarit réunit
        // sous la même condition CONSEIL, ADMIN, DEVELOPER et DELEGATION.
        $utilisateur = User::factory()->create(['type' => 'CONSEIL']);

        $this->actingAs($utilisateur);

        $controleur = app(DashboardController::class);

        return view('backend.dashboard.index', [
            'data' => $controleur->formatData(),
        ])->render();
    }

    /**
     * @dataProvider ancresAttendues
     */
    public function test_l_emplacement_attendu_par_le_javascript_est_present(string $ancre): void
    {
        // On exige que le nom soit suivi d'un guillemet ou d'une espace, donc
        // qu'il termine vraiment le nom de classe.
        //
        // Une simple recherche de sous-chaîne se laisserait berner : renommer la
        // classe en « ...-cash-v2 » la contiendrait toujours, et le test resterait
        // vert alors que le JavaScript, lui, ne trouverait plus rien. C'est le
        // piège classique de l'assertion de présence, et il a été vérifié ici.
        $this->assertMatchesRegularExpression(
            '/' . preg_quote($ancre, '/') . '["\s]/',
            $this->tableauDeBord(),
            "La classe {$ancre} a disparu du tableau de bord : public/js/stats.js ne "
            . "trouvera plus où écrire, et le montant restera sur « Chargement... »."
        );
    }

    /** Les trois montants sont bien réunis sous un seul intitulé. */
    public function test_les_trois_montants_tiennent_dans_une_seule_carte(): void
    {
        $rendu = $this->tableauDeBord();

        // On vise le balisage exact de l'intitulé, et non le mot seul :
        // « Montants » apparaît aussi dans le titre du graphique
        // « Montants dépensés », plus bas dans la même page.
        //
        // ⚠️ L'UNITÉ FAIT PARTIE DE L'INTITULÉ. Elle y a été remontée pour ne
        // plus se répéter sur chacune des trois lignes ; la règle CSS
        // « .dash-card--montants small { display: none } » masque celle que
        // stats.js colle derrière chaque montant. Les deux vont ensemble : si
        // l'unité repart des lignes, elle doit disparaître d'ici.
        $this->assertStringContainsString('>Montants (FCFA)</p>', $rendu);

        // Le troisième montant porte désormais sa nature dans son libellé :
        // le dépôt-vente n'est pas réglé, contrairement aux deux autres.
        $this->assertStringContainsString('Dépôt-vente (Non réglé)', $rendu);

        // La grille à trois colonnes n'appartenait qu'à ces trois cartes-là :
        // sa disparition prouve qu'elles ont bien été réunies, et non juste
        // renommées.
        $this->assertStringNotContainsString('md:grid-cols-3 row', $rendu);
    }
}
