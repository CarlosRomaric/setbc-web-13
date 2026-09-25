<?php

namespace Tests\Feature\Auth;

use App\Services\Signup\SignupDraftRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Validator;
use Tests\Support\ArraySignupDraftRepository;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ASTÉRISQUE DU VERSO DE LA PIÈCE D'IDENTITÉ
 * ============================================================================
 *
 * Deuxième partie du formulaire d'inscription. Le verso de la pièce — du PCA
 * comme du gérant — est obligatoire SAUF si la pièce choisie est un passeport,
 * qui n'en a pas d'exploitable.
 *
 * ----------------------------------------------------------------------------
 *  LE DÉFAUT CORRIGÉ
 * ----------------------------------------------------------------------------
 *
 * L'astérisque était écrit avec « style="display:none;" » et n'apparaissait
 * qu'au premier changement du menu « Type de pièce ». Or ce menu est vide à
 * l'ouverture de la page, et une valeur vide n'est pas « passeport » : le
 * serveur exigeait donc le verso dès le départ, pendant que l'écran le
 * présentait comme facultatif.
 *
 * C'est le même défaut que la sous-préfecture, mais dans l'autre sens : là un
 * astérisque sans règle derrière, ici une règle sans astérisque devant. Les deux
 * font mentir l'écran, et les deux ne se voient qu'au moment de valider.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS COUVRENT, ET CE QU'ILS NE COUVRENT PAS
 * ----------------------------------------------------------------------------
 *
 * Ils vérifient l'état INITIAL de la page, celui que voit quelqu'un qui arrive
 * sur le formulaire, et le raccordent à la règle de validation.
 *
 * Ils ne couvrent pas le basculement au choix d'un passeport : il est fait en
 * JavaScript, qu'aucun test PHP n'exécute. Cette partie-là se vérifie à l'écran.
 */
class AsterisqueVersoPieceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Le formulaire d'inscription est fermé : ses quatre entrées (GET
        // /inscription, /inscription_ et POST signup-step-1/2) renvoient à la
        // page d'indisponibilité sans jamais atteindre le contrôleur (voir
        // InscriptionFermeeTest).
        //
        // Ces tests passent par HTTP : ils ne peuvent donc plus s'exécuter. La
        // logique qu'ils couvrent est INTACTE dans CooperativeSignupController ;
        // elle est seulement devenue inatteignable. Retirer ce skip le jour où
        // l'inscription rouvre : la couverture doit revenir avec elle.
        $this->markTestSkipped("Formulaire d'inscription fermé : ces routes ne servent plus le formulaire.");
    }

    /** Le matricule de l'inscription en cours. */
    private const MATRICULE = 'SC800001';

    /** La deuxième partie du formulaire, telle qu'elle s'affiche à l'ouverture. */
    private function etapeDeux(): string
    {
        $drafts = new ArraySignupDraftRepository();
        $drafts->save(self::MATRICULE, [
            'matricule' => self::MATRICULE,
            'name' => 'COOPERATIVE DE TEST',
            'step-1' => 'ok',
        ]);
        $this->app->instance(SignupDraftRepository::class, $drafts);

        return $this->get('/inscription_?matricule=' . self::MATRICULE)
            ->assertOk()
            ->getContent();
    }

    /**
     * @dataProvider lesDeuxVersos
     */
    public function test_l_asterisque_du_verso_est_visible_a_l_ouverture(string $identifiant): void
    {
        $rendu = $this->etapeDeux();

        // L'astérisque doit être là...
        $this->assertStringContainsString('id="' . $identifiant . '"', $rendu);

        // ... et SURTOUT ne pas être masqué. C'était tout le défaut : la balise
        // existait, mais avec un style="display:none;" que seul un changement du
        // menu « Type de pièce » venait lever.
        $this->assertStringNotContainsString(
            'id="' . $identifiant . '" style="display:none;"',
            $rendu,
            "L'astérisque {$identifiant} part masqué : à l'ouverture, l'écran annonce "
            . "un champ facultatif que le serveur refuse pourtant de laisser vide."
        );
    }

    /** @return array<string, array<int, string>> */
    public function lesDeuxVersos(): array
    {
        return [
            'verso du PCA' => ['pca-verso-required-star'],
            'verso du gérant' => ['manager-verso-required-star'],
        ];
    }

    /**
     * La raison d'être de l'astérisque : sans type choisi, le verso est exigé.
     *
     * Ce test est le pendant serveur du précédent. Si un jour quelqu'un rend le
     * verso facultatif par défaut, celui-ci devient rouge et rappelle qu'il faut
     * alors retirer l'astérisque — sinon les deux se remettent à diverger.
     *
     * @dataProvider lesCasDeTypeDePiece
     */
    public function test_la_regle_serveur_justifie_l_asterisque(string $type, bool $versoExige): void
    {
        $donnees = $type === '' ? [] : ['type_piece_pca' => $type];

        $validateur = Validator::make($donnees, [
            'picture_back_identity_document_pca' => 'nullable|required_unless:type_piece_pca,passeport|image|max:2048',
        ]);

        $this->assertSame(
            $versoExige,
            $validateur->fails(),
            "Type « {$type} » : le verso devrait être " . ($versoExige ? 'exigé' : 'facultatif') . '.'
        );
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public function lesCasDeTypeDePiece(): array
    {
        return [
            // L'état d'ouverture de la page : rien de choisi, verso exigé.
            'aucun type choisi' => ['', true],
            'carte nationale' => ['CNI', true],
            'permis de conduire' => ['PC', true],
            // La seule exception, et la raison pour laquelle l'astérisque se cache.
            'passeport' => ['passeport', false],
        ];
    }
}
