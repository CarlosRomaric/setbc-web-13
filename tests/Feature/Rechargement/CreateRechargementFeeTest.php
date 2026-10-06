<?php

namespace Tests\Feature\Rechargement;

use App\Http\Livewire\Rechargement\CreateRechargement;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE MONTANT HORS FRAIS SURVIT-IL SANS CHAMP À L'ÉCRAN ?
 * ============================================================================
 *
 * C'est LA question posée par la mise en retrait des champs « Frais » et
 * « Montant hors Frais » : maintenant que plus aucun champ ne renvoie
 * rechargement.amount depuis le navigateur, la valeur calculée côté serveur
 * tient-elle d'une requête à l'autre ?
 *
 * Elle tient — et ce n'est pas un hasard. Livewire renvoie au navigateur les
 * attributs d'un modèle QUI FIGURENT DANS LES RÈGLES DE VALIDATION, et les
 * repose au retour. « rechargement.amount » a une règle, donc il fait
 * l'aller-retour. Un attribut sans règle, lui, serait perdu.
 *
 * L'autre garantie testée ici : aucun frais n'étant applicable au rechargement
 * par banque, une passerelle muette ne doit PAS bloquer le formulaire. Le
 * montant du dépôt fait alors foi. Mais si elle rend un barème, il est honoré —
 * les deux cas sont vérifiés séparément, sans quoi un calcul qui ne se ferait
 * jamais passerait inaperçu.
 *
 * ⚠️ CE TEST GARDE UNE DÉPENDANCE INVISIBLE : le jour où quelqu'un retire la
 * règle « rechargement.amount » des $rules, le formulaire cessera de fonctionner
 * sans qu'aucune ligne de la vue n'ait changé.
 *
 * La passerelle de tarification est simulée : aucun appel réseau ne part d'ici.
 */
class CreateRechargementFeeTest extends TestCase
{
    use DatabaseTransactions;

    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();

        $delegation = Delegation::factory()->create();
        $cooperative = Agribusiness::factory()->forDelegation($delegation)->create(['pos_id' => '3942']);

        $this->utilisateur = User::factory()->coop($cooperative)->create();
        $this->actingAs($this->utilisateur);
    }

    /**
     * La passerelle répond : un solde, un barème de frais, une liste de banques.
     *
     * On calque la forme réelle des réponses — « object » à la racine — parce que
     * c'est exactement ce que le composant teste avec isset($fee->object). Une
     * fausse réponse « qui suffit à faire passer le test » finirait par diverger
     * de la vraie et rendrait le test rassurant à tort.
     */
    private function simulerLaPasserelle(int $frais = 500): void
    {
        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test', 'expires_in' => 3600]),
            // ⚠️ LE « feesCode » FAIT PARTIE DE LA RÉPONSE, IL N'EST PAS DÉCORATIF.
            // Quand la passerelle calcule réellement un barème, elle rend TOUJOURS
            // un code avec lui — et c'est ce code, et non « fees », qui dit si la
            // demande atteindra Panelys (voir ReponseBaremeTest). Un faux sans code
            // décrit une réponse qui n'existe pas, et ferait passer pour exploitable
            // un barème que la production refuse.
            '*calculateFeesByAccount*' => Http::response([
                'status' => false,
                'object' => ['feesCode' => '4729161586', 'fees' => $frais],
            ]),
            '*getSoldOfVirtualAccount*' => Http::response(['object' => [['number' => '0123456789', 'balance' => 1000000]]]),
            '*' => Http::response(['object' => []]),
        ]);
    }

    /** Le calcul remplit bien le montant hors frais, sans qu'aucun champ ne l'affiche. */
    public function test_le_montant_hors_frais_est_rempli_par_le_calcul(): void
    {
        $this->simulerLaPasserelle(500);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('amount', '100 000');

        $this->assertNotEmpty(
            $composant->get('rechargement')->amount,
            "Le montant hors frais est resté vide : le calcul n'a pas abouti."
        );
    }

    /**
     * ⚠️ LE TEST QUI RÉPOND À LA QUESTION : la valeur tient d'une requête à l'autre.
     *
     * Chaque « set » de Livewire::test est un aller-retour complet, sérialisation
     * et re-hydratation comprises — donc exactement ce que fait le navigateur.
     */
    public function test_le_montant_hors_frais_survit_a_un_aller_retour(): void
    {
        $this->simulerLaPasserelle(500);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('amount', '100 000');

        $apresCalcul = $composant->get('rechargement')->amount;

        // Une interaction SANS rapport avec le montant : elle force un nouvel
        // aller-retour, ce qui est le seul moyen de vérifier la persistance.
        $composant->set('rechargement.title', 'Approvisionnement du mois');

        $this->assertSame(
            $apresCalcul,
            $composant->get('rechargement')->amount,
            "Le montant hors frais a été perdu entre deux requêtes."
        );
    }

    /**
     * ⚠️ LE CAS QUI COMPTE : passerelle muette, frais retenus à 0.
     *
     * Aucun frais n'est applicable au rechargement par banque. Les deux champs
     * qui les affichaient ont donc disparu de l'écran — et la valeur enregistrée
     * ne peut plus dépendre d'un appel réseau qui aboutit, sinon le formulaire
     * se bloque sur un champ que personne ne voit et ne peut remplir.
     *
     * Quand la passerelle ne rend pas de barème, le montant du dépôt passe donc
     * tel quel. C'est une décision métier, pas un rattrapage technique : si des
     * frais redeviennent applicables, la passerelle les rendra et ils seront
     * honorés — le test précédent le vérifie.
     */
    public function test_une_passerelle_muette_retient_des_frais_nuls(): void
    {
        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test', 'expires_in' => 3600]),
            '*getSoldOfVirtualAccount*' => Http::response(['object' => [['number' => '0123456789']]]),
            // Pas de clé « object » : la passerelle répond, mais sans barème.
            '*calculateFeesByAccount*' => Http::response(['status' => false, 'response' => 'service indisponible']),
            '*' => Http::response(['object' => []]),
        ]);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('amount', '100 000');

        $montantEnregistre = str_replace(' ', '', (string) $composant->get('rechargement')->amount);

        $this->assertSame(
            '100000',
            $montantEnregistre,
            "Frais indisponibles : le montant du dépôt aurait dû passer tel quel."
        );
    }

    /**
     * ⚠️ RÉGRESSION : le composant ne doit écrire AUCUNE propriété non déclarée.
     *
     * Une affectation à une propriété qui n'existe pas — « $this->feeError = null »
     * restée en place après la suppression de la propriété — ne lève rien en PHP :
     * elle crée une propriété dynamique. Livewire, lui, la sérialise, la renvoie
     * au navigateur, et échoue à la requête SUIVANTE avec
     * « PropertyNotFoundException ».
     *
     * D'où ce test : il enchaîne DEUX allers-retours après le calcul, parce que
     * le premier ne suffit pas à faire apparaître le défaut. C'est exactement ce
     * qui l'a laissé passer jusqu'en QA.
     */
    public function test_aucune_propriete_dynamique_n_est_creee(): void
    {
        $this->simulerLaPasserelle(500);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('amount', '100 000')
            ->call('$refresh')
            ->call('$refresh');

        $declarees = array_keys(get_class_vars(CreateRechargement::class));
        $envoyees = array_keys($composant->payload['serverMemo']['data'] ?? []);

        $this->assertEmpty(
            array_diff($envoyees, $declarees),
            'Le composant renvoie des propriétés qui ne sont pas déclarées : '
                . implode(', ', array_diff($envoyees, $declarees))
        );
    }

    /**
     * Le barème est HONORÉ quand la passerelle le rend.
     *
     * Sans ce test, le repli sur zéro pourrait masquer un calcul qui ne se fait
     * jamais : tous les montants passeraient, et personne ne le verrait.
     */
    public function test_des_frais_reels_sont_deduits(): void
    {
        $this->simulerLaPasserelle(500);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('amount', '100 000');

        $montantEnregistre = str_replace(' ', '', (string) $composant->get('rechargement')->amount);

        $this->assertSame('99500', $montantEnregistre);
    }
}
