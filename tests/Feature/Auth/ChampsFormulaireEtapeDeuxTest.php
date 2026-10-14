<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\SignupStepTwoRequest;
use App\Services\Signup\SignupDraftRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ArraySignupDraftRepository;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA DEUXIÈME PARTIE DU FORMULAIRE AFFICHE BIEN TOUS SES CHAMPS
 * ============================================================================
 *
 * Ce test est né d'un ménage : la vue contenait 410 lignes de code mort —
 * une section « Point focal » entièrement commentée, des scripts visant des
 * éléments qui n'existaient plus, trois librairies chargées pour rien.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'IL PROTÈGE
 * ----------------------------------------------------------------------------
 *
 * Supprimer du code mort paraît sans risque, et c'est précisément ce qui le
 * rend dangereux : on ne relit pas ce qu'on efface avec la même attention que
 * ce qu'on écrit. Emporter au passage un champ vivant ne produit aucune erreur.
 * La page s'affiche, le formulaire part, et c'est le serveur qui refuse une
 * donnée que l'écran ne demandait plus — ou pire, l'enregistre vide.
 *
 * On liste donc ici les champs que le serveur EXIGE, et on vérifie que la page
 * les propose tous. Les deux listes viennent de deux endroits différents : les
 * règles de validation d'un côté, le rendu réel de l'autre. C'est ce qui donne
 * sa valeur à la comparaison.
 *
 * ⚠️ Ce test ne dit rien de l'apparence ni de la mise en page : un champ peut
 * être présent et illisible. Il dit seulement qu'aucun n'a disparu.
 */
class ChampsFormulaireEtapeDeuxTest extends TestCase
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
     * Tout champ exigé par le serveur doit exister à l'écran.
     *
     * La liste n'est pas recopiée à la main : elle est LUE dans les règles de
     * validation. Ajouter demain une règle obligatoire sans ajouter le champ
     * correspondant rendra donc ce test rouge tout seul, sans que personne ait
     * pensé à le mettre à jour.
     */
    public function test_chaque_champ_exige_par_le_serveur_est_present_a_l_ecran(): void
    {
        $rendu = $this->etapeDeux();

        $regles = (new SignupStepTwoRequest())->rules();

        $obligatoires = [];
        foreach ($regles as $champ => $regle) {
            $texte = is_array($regle)
                ? implode('|', array_filter($regle, 'is_string'))
                : (string) $regle;

            if (strpos($texte, 'required') !== false) {
                $obligatoires[] = $champ;
            }
        }

        $this->assertNotEmpty($obligatoires, 'Aucune règle obligatoire lue : le test ne vérifie plus rien.');

        foreach ($obligatoires as $champ) {
            $this->assertStringContainsString(
                'name="' . $champ . '"',
                $rendu,
                "Le champ « {$champ} » est exigé par SignupStepTwoRequest mais n'apparaît plus "
                . "dans la page. Le formulaire ne peut donc plus être envoyé complet."
            );
        }
    }

    /**
     * Le code mort retiré ne revient pas.
     *
     * La section « Point focal » était commentée depuis longtemps, et du
     * JavaScript vivant continuait pourtant de s'adresser à ses éléments. Une
     * remise en service devra être délibérée : rétablir le balisage ET les
     * règles de validation qui l'accompagnent, aujourd'hui absentes.
     */
    public function test_la_section_point_focal_n_est_pas_reapparue_sans_ses_regles(): void
    {
        $rendu = $this->etapeDeux();

        $regles = (new SignupStepTwoRequest())->rules();

        if (isset($regles['deleguelastname'])) {
            // Les règles sont revenues : le balisage a le droit de revenir aussi.
            return;
        }

        $this->assertStringNotContainsString(
            'name="deleguelastname"',
            $rendu,
            "La section « Point focal » est de retour à l'écran, mais aucune règle de "
            . "validation ne l'accompagne : ses champs seraient affichés comme obligatoires "
            . "sans que rien ne les vérifie."
        );
    }
}
