<?php

namespace Tests\Feature\Agribusiness;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Agribusiness\AgribusinessExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE CONTENU DE L'EXTRACTION EXCEL DES COOPÉRATIVES
 * ============================================================================
 *
 * Le périmètre — qui exporte quoi — est vérifié à part, dans
 * AgribusinessExportScopeTest. Ce fichier-ci s'occupe de ce qu'il y a DANS les
 * cellules, et de ce que le fichier coûte à produire.
 *
 * ----------------------------------------------------------------------------
 *  LE TEST QUI COMPTE LE PLUS EST LE PREMIER
 * ----------------------------------------------------------------------------
 *
 * Les deux colonnes chiffrées étaient calculées par des méthodes de modèle
 * appelées UNE FOIS PAR COOPÉRATIVE. Elles sont maintenant calculées par la
 * requête. On ne déplace pas un calcul de chiffres sans le prouver : le premier
 * test exécute les DEUX versions sur les mêmes données et exige le même
 * résultat.
 *
 * C'est plus solide qu'un test qui écrit « 150 » à la main : celui-ci se
 * contenterait de figer ce que la nouvelle version produit, sans jamais dire si
 * c'est bien ce que l'ancienne produisait.
 */
class AgribusinessExportServiceTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private Year $campagne;
    private Delegation $delegation;
    private User $exportateur;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ Toute campagne créée ici passe par CETTE spéculation. Sans
        // « forSpeculation() », la factory en fabrique une seconde nommée
        // « Cacao », et la résolution de la campagne de référence — qui prend la
        // première ligne venue — peut tomber sur la mauvaise : toutes les
        // quantités valent alors 0, sans erreur.
        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $this->delegation = Delegation::factory()->create(['delegation_name' => 'DELEGATION NORD']);

        // Un profil global : il exporte toutes les coopératives, ce qui évite de
        // mêler des questions de périmètre à des questions de contenu.
        $this->exportateur = User::factory()->create(['type' => 'PANELYS']);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /** Une coopérative exportable (référence « SC… », sinon elle est invisible). */
    private function cooperative(string $reference, ?Delegation $delegation = null): Agribusiness
    {
        return Agribusiness::factory()->create([
            'reference' => $reference,
            'delegation_id' => func_num_args() > 1 ? optional($delegation)->id : $this->delegation->id,
            'phone' => '0102030405',
        ]);
    }

    /** Un utilisateur d'un type donné, rattaché à la coopérative. */
    private function membre(Agribusiness $coop, string $type): User
    {
        return User::factory()->create(['type' => $type, 'agribusiness_id' => $coop->id]);
    }

    /**
     * Un achat saisi par un utilisateur de la coopérative, avec ses sacs.
     *
     * ⚠️ Les sacs sont insérés en SQL DIRECT, jamais via PurchaseItem::create() :
     * l'observer du modèle programme un register_shutdown_function qui s'exécute
     * APRÈS le rollback de DatabaseTransactions, d'où une erreur fatale masquée
     * (EXIT 255 alors que la suite s'annonce verte). Piège connu du dépôt.
     */
    private function achat(User $acheteur, array $poidsDesSacs, ?Year $campagne = null, ?string $date = null): void
    {
        $purchase = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser($acheteur)
            ->forYear($campagne ?? $this->campagne)
            ->create($date ? ['created_at' => $date] : []);

        foreach ($poidsDesSacs as $poids) {
            DB::table('purchase_items')->insert([
                'id' => (string) Str::uuid(),
                'purchase_id' => $purchase->id,
                'weight' => $poids,
                'amount' => $poids * 10,
                'code' => 'SAC' . strtoupper(Str::random(6)),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** Un chargement effectué par un ADG de la coopérative. */
    private function chargement(User $adg, int $quantite): void
    {
        DB::table('chargements')->insert([
            'id' => (string) Str::uuid(),
            'reference' => 'CHG' . strtoupper(Str::random(6)),
            'user_id' => $adg->id,
            'speculation_id' => $this->cacao->id,
            'year_id' => $this->campagne->id,
            'quantity' => $quantite,
            'load_quantity' => $quantite,
            'status' => 'Terminé',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Le service, pour l'exportateur global.
     *
     * ⚠️ La période porte désormais sur l'ACTIVITÉ, et non plus sur la date de
     * création : elle voyage donc dans un CampagnePeriode, qui connaît la
     * campagne et ses bornes, au lieu de deux chaînes anonymes.
     */
    private function service($speculationId = null, $yearId = null, ?\App\Support\CampagnePeriode $periode = null, array $criteres = []): AgribusinessExportService
    {
        return new AgribusinessExportService($this->exportateur, $speculationId, $yearId, $periode, $criteres);
    }

    /** La ligne du fichier correspondant à une référence. */
    private function ligne(array $lignes, string $reference): ?array
    {
        foreach ($lignes as $ligne) {
            if ($ligne['Identifiant'] === $reference) {
                return $ligne;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------------
    // 1. L'ÉQUIVALENCE AVEC LES ANCIENNES MÉTHODES
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI AUTORISE LE DÉPLACEMENT DU CALCUL.
     *
     * On exécute les DEUX versions sur les mêmes données :
     *
     *   - l'ancienne : Agribusiness::agribusinessBuyQuery(), appelée par
     *     coopérative ;
     *   - la nouvelle : la colonne remontée par la requête d'export.
     *
     * Elles doivent donner le MÊME chiffre. Tant que l'ancienne méthode existe
     * — elle sert encore ailleurs, notamment à BuyerTable — ce test reste la
     * meilleure preuve que rien n'a bougé dans les fichiers reçus.
     *
     * ⚠️ L'ÉQUIVALENCE PORTAIT AUSSI SUR « Qté en stock », colonne retirée du
     * fichier. Le décor garde son ADG qui charge et son achat sur une campagne
     * passée : ils ne servent plus à comparer un stock, mais ils vérifient
     * toujours que la quantité achetée IGNORE l'un et l'autre.
     */
    public function test_les_valeurs_sont_identiques_a_celles_des_anciennes_methodes(): void
    {
        $ancienne = Year::factory()->past()->forSpeculation($this->cacao)->create();

        $coop = $this->cooperative('SCEQUIV');

        $premierDelegue = $this->membre($coop, 'delegue');
        $secondDelegue = $this->membre($coop, 'delegue');
        $adg = $this->membre($coop, 'ADG');

        $this->achat($premierDelegue, [100, 50]);
        $this->achat($secondDelegue, [25]);
        $this->achat($premierDelegue, [900], $ancienne);
        $this->chargement($adg, 60);

        // L'ancienne quantité achetée lit la session : on la place dans l'état où
        // le service se trouve aussi (aucune spéculation choisie).
        session()->forget(['speculation_id', 'year_id']);

        $attenduAchat = Agribusiness::agribusinessBuyQuery($coop->id);

        $ligne = $this->ligne($this->service()->rows(), 'SCEQUIV');

        $this->assertNotNull($ligne, "La coopérative n'apparaît pas dans l'export.");

        $this->assertSame(
            format_amount($attenduAchat) . ' ',
            $ligne['Qté achetée (Kg)'],
            'La quantité achetée diffère de celle de Agribusiness::agribusinessBuyQuery().'
        );

        // Et le chiffre n'est pas nul, sinon l'égalité ne prouverait rien :
        // 175 achetés sur la campagne, l'achat de 900 sur la campagne passée
        // restant bien en dehors.
        $this->assertSame('175 ', $ligne['Qté achetée (Kg)']);

        $this->assertArrayNotHasKey(
            'Qté en stock (Kg)',
            $ligne,
            'La colonne a ete retiree du fichier : elle ne doit plus reapparaitre.'
        );
    }

    /**
     * ⚠️ « Qté achetée » NE FILTRE PAS LE TYPE DE L'ACHETEUR.
     *
     * C'est la règle d'origine, reproduite telle quelle : un achat saisi par un
     * utilisateur qui n'est pas délégué entre quand même dans cette colonne.
     *
     * ⚠️ CE TEST OPPOSAIT CETTE COLONNE À « Qté en stock », qui ne comptait QUE
     * les délégués et ne déduisait QUE les ADG. Le stock ayant quitté le
     * fichier, il ne reste que la moitié encore vérifiable — mais elle vaut
     * d'être gardée : c'est elle qui empêche qu'on « harmonise » un jour cette
     * colonne sur le type d'acheteur, en croyant corriger une incohérence.
     */
    public function test_la_quantite_achetee_ne_filtre_pas_le_type_d_acheteur(): void
    {
        $coop = $this->cooperative('SCTYPES');

        $this->achat($this->membre($coop, 'delegue'), [100]);
        $this->achat($this->membre($coop, 'CONSEIL'), [500]);

        $ligne = $this->ligne($this->service()->rows(), 'SCTYPES');

        // Les deux achats, soit 600 : le type de l'acheteur n'entre pas en compte.
        $this->assertSame('600 ', $ligne['Qté achetée (Kg)']);
    }

    // ------------------------------------------------------------------------
    // 2. LE COÛT
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI EMPÊCHE L'EXPORT DE REDEVENIR INEXPLOITABLE.
     *
     * L'export N'EST PAS PAGINÉ : il traverse tout le périmètre de
     * l'utilisateur. Une requête de trop par ligne y devient donc une requête par
     * coopérative exportée. Les deux colonnes chiffrées en coûtaient huit à elles
     * seules — soit des dizaines de milliers de requêtes pour un seul fichier.
     *
     * On compare un export d'une coopérative à un export de six : le nombre de
     * requêtes doit être IDENTIQUE.
     */
    public function test_le_nombre_de_requetes_ne_depend_pas_du_nombre_de_cooperatives(): void
    {
        $premiere = $this->cooperative('SCCOUT1');
        $this->achat($this->membre($premiere, 'delegue'), [100]);

        $avec1 = $this->compterRequetesDeLExport();

        foreach (range(2, 6) as $i) {
            $coop = $this->cooperative('SCCOUT' . $i);
            $this->achat($this->membre($coop, 'delegue'), [100, 50]);
            $this->chargement($this->membre($coop, 'ADG'), 30);
        }

        $avec6 = $this->compterRequetesDeLExport();

        $this->assertSame(
            $avec1,
            $avec6,
            "L'export passe de {$avec1} à {$avec6} requêtes quand on ajoute 5 coopératives : "
                . "le coût suit encore les lignes, le fichier ne se produira pas en production."
        );
    }

    /** Compte les requêtes nécessaires pour produire toutes les lignes du fichier. */
    private function compterRequetesDeLExport(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->service()->rows();

        $nombre = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $nombre;
    }

    // ------------------------------------------------------------------------
    // 3. LES DÉFAUTS CORRIGÉS
    // ------------------------------------------------------------------------

    /**
     * 🐞 L'EXPORT IGNORAIT LA SPÉCULATION CHOISIE À L'ÉCRAN.
     *
     * La quantité achetée passait par Agribusiness::agribusinessBuyQuery(), qui
     * lit « session('speculation_id') ». Or un job de queue N'A PAS DE SESSION :
     * l'appel renvoyait null et le calcul retombait toujours sur le Cacao. Un
     * utilisateur ayant choisi Café recevait donc un fichier qui ne correspondait
     * pas à son écran, sans le moindre avertissement.
     *
     * La spéculation est désormais REMISE au service. Ce test le vérifie sur le
     * cas le plus parlant : « tout », qui doit additionner les deux spéculations.
     */
    public function test_la_speculation_transmise_change_la_quantite_achetee(): void
    {
        $cafe = Speculation::factory()->cafe()->create();
        $campagneCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        $coop = $this->cooperative('SCSPEC');
        $delegue = $this->membre($coop, 'delegue');

        $this->achat($delegue, [100]);                    // campagne Cacao
        $this->achat($delegue, [40], $campagneCafe);      // campagne Café

        // Par défaut : le Cacao seul.
        $parDefaut = $this->ligne($this->service()->rows(), 'SCSPEC');
        $this->assertSame('100 ', $parDefaut['Qté achetée (Kg)']);

        // Avec « tout » : les deux campagnes en cours.
        $avecTout = $this->ligne($this->service('tout')->rows(), 'SCSPEC');
        $this->assertSame('140 ', $avecTout['Qté achetée (Kg)']);
    }

    /**
     * 🐞 UNE COOPÉRATIVE SANS DÉLÉGATION FAISAIT ÉCHOUER LE JOB ENTIER.
     *
     * La ligne lisait « $row->delegation->delegation_name » sans garde, alors que
     * « agribusinesses.delegation_id » est nullable en base. Côté queue, cela ne
     * produit pas un message à l'écran : le job échoue, repart en file d'attente,
     * et l'utilisateur attend un mail qui n'arrivera jamais.
     */
    public function test_une_cooperative_sans_delegation_n_interrompt_plus_l_export(): void
    {
        $this->cooperative('SCAVECDEL');
        $this->cooperative('SCSANSDEL', null);

        $lignes = $this->service()->rows();

        $sansDelegation = $this->ligne($lignes, 'SCSANSDEL');

        $this->assertNotNull($sansDelegation, "La coopérative sans délégation a fait disparaître l'export.");
        $this->assertNull($sansDelegation['Delegation régionale']);

        // Et celle qui en a une porte bien son nom : l'absence de l'une n'efface
        // pas l'autre.
        $this->assertSame('DELEGATION NORD', $this->ligne($lignes, 'SCAVECDEL')['Delegation régionale']);
    }

    // ------------------------------------------------------------------------
    // 4. LA FORME DU FICHIER
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST DE BOUT EN BOUT : ON ÉCRIT LE VRAI FICHIER, PUIS ON LE RELIT.
     *
     * C'est le chemin de production intégral — la requête cloisonnée, le calcul
     * des colonnes, l'écriture en flux — vérifié en rouvrant le classeur avec
     * PhpSpreadsheet, un lecteur indépendant.
     *
     * Il couvre au passage deux choses qu'aucun test de valeurs ne verrait :
     * que l'en-tête est bien présent et en gras, et que **les cellules sont dans
     * l'ordre des intitulés**. Ce dernier point compte : en-têtes et valeurs sont
     * produits par deux méthodes différentes (ENTETES et ligne()), et les
     * désynchroniser donnerait un fichier d'apparence normale mais aux colonnes
     * décalées — le pire des défauts, puisqu'il se lit comme une donnée fausse et
     * non comme une erreur.
     */
    public function test_le_fichier_ecrit_contient_les_entetes_et_les_lignes(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped("L'extension PHP « zip » est absente.");
        }

        $coop = $this->cooperative('SCFICHIER');
        $this->achat($this->membre($coop, 'delegue'), [100]);

        $chemin = tempnam(sys_get_temp_dir(), 'exp') . '.xlsx';

        $ecrites = $this->service()->ecrireClasseur($chemin);

        $this->assertSame(1, $ecrites);

        $feuille = IOFactory::load($chemin)->getActiveSheet();
        $contenu = $feuille->toArray();
        @unlink($chemin);

        $this->assertSame(AgribusinessExportService::ENTETES, $contenu[0]);
        $this->assertTrue($feuille->getStyle('A1')->getFont()->getBold(), "L'en-tête n'est pas en gras.");

        // La ligne de données, dans l'ordre des intitulés.
        $this->assertSame('SCFICHIER', $contenu[1][0]);        // Identifiant
        $this->assertSame('DELEGATION NORD', $contenu[1][3]);  // Delegation régionale
        $this->assertSame('01 02 03 04 05', $contenu[1][4]);   // Contact
        // ⚠️ INDICE 5, ET NON 6. Le retrait de « Qté en stock » a décalé toutes
        // les colonnes suivantes d'un rang vers la gauche. Ce test est la
        // démonstration du risque que porte ce genre de changement pour les
        // destinataires qui lisent le fichier par numéro de colonne.
        $this->assertSame('100', trim($contenu[1][5]));        // Qté achetée
    }

    /**
     * ⚠️ SANS AUCUNE COOPÉRATIVE, LE FICHIER GARDE SES EN-TÊTES.
     *
     * L'ancienne version les déduisait des CLÉS DE LA PREMIÈRE LIGNE
     * (« array_keys($data[0]) » dans ExportExcel) : sans donnée, il n'y avait pas
     * de première ligne, et le classeur partait SANS AUCUN en-tête. Son
     * destinataire ne savait même pas quelles colonnes étaient attendues — d'où
     * la ligne vide qu'il fallait inventer, uniquement pour porter des clés.
     *
     * Les en-têtes sont maintenant écrits indépendamment des données.
     */
    public function test_un_export_vide_garde_ses_entetes_sans_ligne_factice(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped("L'extension PHP « zip » est absente.");
        }

        $chemin = tempnam(sys_get_temp_dir(), 'exp') . '.xlsx';

        $this->assertSame(0, $this->service()->ecrireClasseur($chemin));

        $contenu = IOFactory::load($chemin)->getActiveSheet()->toArray();
        @unlink($chemin);

        // Les en-têtes, et rien d'autre : plus de ligne vide factice.
        $this->assertCount(1, $contenu);
        $this->assertSame(AgribusinessExportService::ENTETES, $contenu[0]);
    }

    /** Le contact est présenté par groupes de deux chiffres, comme à l'écran. */
    public function test_le_contact_est_groupe_par_deux_chiffres(): void
    {
        $this->cooperative('SCTEL');

        $ligne = $this->ligne($this->service()->rows(), 'SCTEL');

        $this->assertSame('01 02 03 04 05', $ligne['Contact']);
    }

    /** Les bornes de période filtrent sur la date de création. */
    /**
     * ============================================================================
     *  🐞 LES BORNES DE PÉRIODE PORTAIENT SUR LA DATE DE CRÉATION
     * ============================================================================
     *
     * ⚠️ C'EST UN CHANGEMENT DE SENS ASSUMÉ, PAS UNE RÉGRESSION. La fenêtre
     * d'export demandait deux dates qui filtraient sur
     * `agribusinesses.created_at` — la date d'ENREGISTREMENT de la coopérative
     * dans SETBC — alors que l'écran, lui, parle d'ACTIVITÉ.
     *
     * Les deux questions n'ont rien à voir : une coopérative créée en 2019 et qui
     * achète tous les jours était ABSENTE d'un export « du 1er au 15 septembre »,
     * tandis qu'une coopérative créée le 2 septembre et qui n'a jamais rien
     * acheté y figurait. Le fichier ne disait donc pas ce que son destinataire
     * croyait lire.
     *
     * La période porte désormais sur les achats, comme à l'écran.
     */
    public function test_les_bornes_de_periode_portent_sur_l_activite(): void
    {
        $ancienne = $this->cooperative('SCVIEILLE');
        $recente = $this->cooperative('SCRECENTE');

        // Les deux existent depuis longtemps : la date de CRÉATION ne doit plus
        // jouer aucun rôle.
        $ancienne->forceFill(['created_at' => '2024-01-15 10:00:00'])->save();
        $recente->forceFill(['created_at' => '2024-01-15 10:00:00'])->save();

        // Seule la seconde a acheté pendant la période demandée.
        $this->achat($this->membre($ancienne, 'delegue'), [100], null, '2025-10-05 08:00:00');
        $this->achat($this->membre($recente, 'delegue'), [100], null, '2025-11-15 08:00:00');

        $periode = \App\Support\CampagnePeriode::pour($this->campagne->id, '2025-11-01', '2025-11-30');

        $lignes = $this->service(null, null, $periode)->rows();

        $this->assertNotNull($this->ligne($lignes, 'SCRECENTE'));
        $this->assertSame('0', trim($this->ligne($lignes, 'SCVIEILLE')['Qté achetée (Kg)']));
    }
}
