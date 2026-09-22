<?php

namespace Tests\Feature\Chargement;

use App\Jobs\ExportChargementItemDataJob;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  EXPORTER TOUT UN CHARGEMENT — ET RIEN DE PLUS
 * ============================================================================
 *
 * L'extraction des éléments d'un chargement imposait une période, et cette
 * période était forcée à SEPT JOURS : la date de fin était calculée à « début
 * + 7 jours » et le champ était en lecture seule. Un chargement étalé sur trois
 * semaines demandait donc trois extractions, à recoller à la main.
 *
 * La période a d'abord été rendue facultative, puis RETIRÉE tout à fait : un
 * chargement est déjà un périmètre arrêté, et découper son contenu par date de
 * saisie ne répond à aucune question métier. L'extraction porte donc toujours
 * sur le chargement entier.
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUE CES TESTS PROTÈGENT VRAIMENT
 * ----------------------------------------------------------------------------
 *
 * Retirer les dates n'était pas anodin. Elles bornaient la requête par effet de
 * bord, et masquaient un défaut de périmètre : le filtre sur le chargement — et
 * le cloisonnement par coopérative écrit dans le même « if » — ne s'appliquait
 * QUE si un chargement_id était présent. Ce chargement_id vient de la session ;
 * une session vide donne null, et le classeur partait alors avec TOUS les
 * éléments de chargement de la base.
 *
 * Tant que les dates étaient obligatoires, le dégât restait borné à une semaine.
 * Sans elles, c'est la base entière. D'où le test du chargement absent, qui est
 * le vrai sujet de ce fichier : une restriction qui DISPARAÎT ne se remarque pas
 * à l'usage, puisque tout fonctionne — en trop large.
 *
 * ⚠️ AUCUN TEST NE POSE DE SESSION. C'est délibéré : le job tourne dans un
 * worker de queue, où il n'y en a pas. Tout ce dont il a besoin doit voyager
 * dans ses propres paramètres.
 */
class ChargementItemExportTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    private Chargement $chargement;
    private User $gerant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monterLeDecor();

        // Un chargement de la coopérative, avec trois sacs.
        $this->acheter($this->delegueA, [
            '0724000000001' => 60,
            '0724000000002' => 60,
            '0724000000003' => 60,
        ]);

        $this->chargement = $this->chargementScanne([
            '0724000000001',
            '0724000000002',
            '0724000000003',
        ]);

        // Un sac chargé il y a un mois : hors de toute fenêtre de sept jours.
        // ⚠️ IL RESTE LE CŒUR DU DÉCOR. Tant qu'il sort dans le fichier, on sait
        // qu'aucune borne temporelle ne s'est réintroduite quelque part.
        $this->daterLeSac('0724000000003', now()->subMonth());

        $this->gerant = $this->compte('COOPERATIVE', $this->coop);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /** Repositionne dans le temps la ligne de chargement portant ce code. */
    private function daterLeSac(string $code, $date): void
    {
        $ligne = ChargementItem::whereHas('sealed', function ($q) use ($code) {
            $q->where('code', $code);
        })->firstOrFail();

        // update() passerait par les timestamps automatiques d'Eloquent, qui
        // réécriraient created_at : on écrit donc la colonne directement.
        DB::table('chargement_items')->where('id', $ligne->id)->update(['created_at' => $date]);
    }

    /**
     * Les scellés présents dans le classeur que produiraient ces critères.
     *
     * @return array|null null quand le job refuse d'exporter quoi que ce soit.
     */
    private function scellesDuFichier(?User $demandeur, $chargementId): ?array
    {
        $job = new ExportChargementItemDataJob(
            [
                'userId' => $demandeur ? $demandeur->id : null,
                'chargement_id' => $chargementId,
            ],
            'destinataire@example.test',
            'fichier-de-test'
        );

        $lignes = $job->donnees();

        if ($lignes === null) {
            return null;
        }

        return array_map('trim', array_column($lignes, 'scellé'));
    }

    // ------------------------------------------------------------------------
    // LE CHARGEMENT ENTIER, TOUJOURS
    // ------------------------------------------------------------------------

    public function test_le_fichier_contient_tout_le_chargement(): void
    {
        $scelles = $this->scellesDuFichier($this->gerant, $this->chargement->id);

        // Les trois sacs, y compris celui d'il y a un mois.
        $this->assertCount(3, $scelles);
        $this->assertContains(
            '0724000000003',
            $scelles,
            "Le sac le plus ancien doit sortir : aucune borne temporelle ne s'applique plus."
        );
    }

    /**
     * ⚠️ LE JOB N'ACCEPTE PLUS DE DATES DU TOUT.
     *
     * Ce test ne regarde pas un résultat mais une SIGNATURE, et c'est voulu :
     * tant qu'un paramètre de date subsiste, un appelant peut le remplir et
     * produire un fichier partiel que rien, à la lecture, ne distinguerait d'un
     * fichier complet. Le seul moyen sûr de fermer ce chemin est qu'il n'existe
     * pas.
     */
    public function test_le_job_n_expose_aucune_borne_temporelle(): void
    {
        $parametres = (new \ReflectionMethod(ExportChargementItemDataJob::class, '__construct'))
            ->getParameters();

        $noms = array_map(fn ($p) => $p->getName(), $parametres);

        $this->assertSame(['queryChargementItem', 'email', 'filename'], $noms);

        foreach (['startDate', 'endDate'] as $disparu) {
            $this->assertFalse(
                property_exists(ExportChargementItemDataJob::class, $disparu),
                "La propriete {$disparu} doit avoir disparu du job."
            );
        }
    }

    /**
     * La fenêtre d'export ne demande plus qu'une adresse.
     */
    public function test_la_fenetre_ne_propose_plus_de_periode(): void
    {
        foreach (['startDate', 'endDate', 'dateError'] as $disparu) {
            $this->assertFalse(
                property_exists(\App\Http\Livewire\ChargementItem\ChargementItemExcel::class, $disparu),
                "La propriete {$disparu} doit avoir disparu de la fenetre d'export."
            );
        }
    }

    // ------------------------------------------------------------------------
    // LE PÉRIMÈTRE — CE QUE LES DATES MASQUAIENT
    // ------------------------------------------------------------------------

    public function test_sans_chargement_cible_rien_n_est_exporte(): void
    {
        // Le cas d'une session vide. Avant, le filtre disparaissait et le
        // fichier emportait toute la base.
        $this->assertNull(
            $this->scellesDuFichier($this->gerant, null),
            "Sans chargement ciblé, le job ne doit RIEN exporter."
        );

        $this->assertNull($this->scellesDuFichier($this->gerant, ''));
    }

    public function test_une_cooperative_n_exporte_pas_le_chargement_d_une_autre(): void
    {
        $gerantVoisin = $this->compte('COOPERATIVE', $this->coopVoisine);

        $scelles = $this->scellesDuFichier($gerantVoisin, $this->chargement->id);

        $this->assertSame([], $scelles, "Le chargement d'une autre coopérative ne doit rien rendre.");
    }

    public function test_un_chargement_vide_ne_rend_aucune_ligne(): void
    {
        $vide = $this->chargementScanne([], 'En attente');

        $this->assertSame([], $this->scellesDuFichier($this->gerant, $vide->id));
    }
}
