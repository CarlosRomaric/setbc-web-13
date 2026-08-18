<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Purchase\PurchaseExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA COMMANDE QUI MESURE LE COÛT RÉEL D'UNE EXTRACTION
 * ============================================================================
 *
 * « purchases:measure-export » existe parce que le plafond de 100 000 lignes
 * (config/setbc.php) est calibré sur un raisonnement FAUX : il suppose un coût
 * constant par ligne, alors que la lecture par décalage fait croître le coût en
 * N². Elle est destinée à être lancée en QA et en PRODUCTION, sur SQL Server.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI CETTE COMMANDE MÉRITE DES TESTS ALORS QU'ELLE NE FAIT « QUE MESURER »
 * ----------------------------------------------------------------------------
 *
 * Parce qu'on va CROIRE ce qu'elle affiche, et en tirer un plafond qui protégera
 * — ou non — la production. Une commande de mesure qui se trompe de périmètre, ou
 * qui compte les mauvaises requêtes, donne un chiffre rassurant et faux. C'est
 * exactement le genre d'erreur qu'on ne rattrape jamais, puisqu'on n'a rien
 * d'autre à quoi la comparer.
 *
 * Et surtout : elle sera lancée EN PRODUCTION. Une commande d'extraction qui
 * enverrait un mail par mégarde expédierait des données réelles à un tiers.
 */
class MeasurePurchaseExportCommandTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * De quoi produire TROIS paquets.
     *
     * ⚠️ En dessous, la commande n'affiche ni le tableau des paquets ni la
     * projection — et ce sont précisément les deux chemins qui portent toute sa
     * valeur. Les mesures locales (47 achats dans le périmètre) ne les
     * atteignaient pas : sans ce volume, on livrerait du code jamais exécuté.
     */
    private const LIGNES = 1500;

    private const DEBUT = '2026-05-01';

    private const FIN = '2026-05-31';

    /**
     * Monte un décor national et rend le compte qui extrait.
     *
     * Le profil CONSEIL est NATIONAL : c'est celui que la commande choisit par
     * défaut, et le pire cas — donc celui sur lequel un plafond doit se calibrer.
     */
    private function decor(int $nombre): User
    {
        $cacao = Speculation::factory()->cacao()->create();
        $campagne = Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        // ⚠️ Insertion en masse à partir d'un modèle de factory : 1 500 appels de
        // factory créeraient 1 500 producteurs et rendraient ce test insupportable.
        $modele = Purchase::factory()
            ->byUser($delegue)
            ->forYear($campagne)
            ->create(['reference' => 'MES-0', 'created_at' => '2026-05-05 10:00:00']);

        $attributs = $modele->getAttributes();

        foreach (array_chunk(range(1, $nombre - 1), 500) as $paquet) {
            $lignes = [];

            foreach ($paquet as $i) {
                $ligne = $attributs;
                $ligne['id'] = (string) Str::uuid();
                $ligne['reference'] = 'MES-' . $i;

                $lignes[] = $ligne;
            }

            DB::table('purchases')->insert($lignes);
        }

        return User::factory()->create(['type' => 'CONSEIL']);
    }

    /**
     * Lance la commande et rend [code de sortie, sortie texte].
     *
     * ⚠️ ON PASSE PAR Artisan::call() ET NON PAR $this->artisan().
     * « expectsOutputToContain() » n'existe qu'à partir de Laravel 9 ; ce dépôt est
     * en 8.65. Et « expectsOutput() » exige une ligne EXACTE, ce qui est
     * inutilisable ici : la sortie contient des durées et des tableaux formatés qui
     * changent à chaque passage. On capture donc la sortie et on y cherche des
     * fragments stables.
     *
     * @return array{0: int, 1: string}
     */
    private function mesurer(array $options = []): array
    {
        $code = Artisan::call('purchases:measure-export', array_merge([
            '--start' => self::DEBUT,
            '--end' => self::FIN,
        ], $options));

        return [$code, Artisan::output()];
    }

    /**
     * ⚠️ LE TEST QUI COMPTE LE PLUS : AUCUN MAIL, JAMAIS.
     *
     * Cette commande est faite pour tourner en PRODUCTION, sur des achats réels.
     * Le job d'extraction, lui, expédie le fichier par mail — et la commande
     * appelle le même service. Si quelqu'un « factorisait » un jour la commande
     * pour réutiliser le job, elle enverrait des données de production à
     * l'adresse qui traîne dans le code. Ce test l'interdit.
     */
    public function test_la_commande_n_envoie_jamais_de_mail(): void
    {
        Mail::fake();

        $this->decor(600);

        [$code] = $this->mesurer();

        $this->assertSame(0, $code);
        Mail::assertNothingSent();
    }

    /**
     * Le volume annoncé est celui du service — la commande ne doit pas mesurer
     * autre chose que ce que l'utilisateur extrairait vraiment.
     */
    public function test_la_commande_annonce_le_volume_du_perimetre_national(): void
    {
        $this->decor(600);

        [$code, $sortie] = $this->mesurer();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('600 achats', $sortie);
        $this->assertStringContainsString('600 lignes', $sortie);
    }

    /**
     * ⚠️ LE CHEMIN QUI PORTE TOUTE LA VALEUR DE LA COMMANDE.
     *
     * Le tableau des paquets et la projection ne s'affichent qu'à partir de trois
     * paquets. C'est là que se lit la pente : si un paquet coûte plus cher que le
     * précédent, le coût quadratique est RÉEL sur cette base. Sans ce test, ce
     * code partirait en production sans avoir jamais été exécuté.
     */
    public function test_a_partir_de_trois_paquets_la_commande_detaille_et_projette(): void
    {
        $this->decor(self::LIGNES);

        [$code, $sortie] = $this->mesurer();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Lecture par paquets', $sortie);
        $this->assertStringContainsString('Projection', $sortie);
        $this->assertStringContainsString('SETBC_EXPORT_PURCHASE_MAX_ROWS', $sortie);
    }

    /**
     * Sous trois paquets, la commande le DIT au lieu d'afficher une projection
     * bâtie sur deux points — qui serait du bruit présenté comme un résultat.
     */
    public function test_sous_trois_paquets_la_commande_refuse_de_projeter(): void
    {
        $this->decor(200);

        [$code, $sortie] = $this->mesurer();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Trop peu de paquets pour projeter', $sortie);
        $this->assertStringNotContainsString('Projection', $sortie);
    }

    /**
     * Le tableau doit compter EXACTEMENT autant de paquets que le service en lit.
     *
     * ⚠️ La commande situe chaque paquet grâce à PurchaseExportService::TAILLE_PAQUET.
     * Si cette constante changeait sans que la commande le sache, le tableau
     * parlerait de décalages qui n'existent pas — et la projection, bâtie dessus,
     * donnerait un plafond faux.
     *
     * ⚠️ **SUR UN MULTIPLE EXACT, IL Y A UN PAQUET DE PLUS QU'ON NE CROIT** — 1 500
     * lignes par paquets de 500 en font QUATRE, pas trois. « lazy() » ne s'arrête
     * que lorsqu'un paquet rend MOINS de lignes que la taille demandée
     * (BuildsQueries : « if ($results->count() < $chunkSize) return; »). Quand le
     * volume tombe juste, le troisième paquet en rend exactement 500 : la boucle
     * continue et lance une quatrième requête, qui ne rend rien.
     *
     * Ce n'est pas anodin en production : cette requête à vide porte le décalage le
     * PLUS GRAND de tout le parcours. Elle fait donc parcourir puis jeter
     * l'intégralité de la sélection, pour zéro ligne écrite.
     */
    public function test_le_tableau_compte_autant_de_paquets_que_le_service_en_lit(): void
    {
        $this->decor(self::LIGNES);

        $taille = PurchaseExportService::TAILLE_PAQUET;

        $attendus = self::LIGNES % $taille === 0
            ? intdiv(self::LIGNES, $taille) + 1
            : (int) ceil(self::LIGNES / $taille);

        [$code, $sortie] = $this->mesurer();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('#' . $attendus, $sortie);
        $this->assertStringNotContainsString('#' . ($attendus + 1), $sortie);
    }

    /**
     * Un compte inexistant est refusé franchement, avec un code d'erreur.
     *
     * ⚠️ Sans ce garde, la commande retomberait sur son compte par défaut et
     * mesurerait un AUTRE périmètre que celui demandé — en l'annonçant comme
     * étant le bon.
     */
    public function test_un_compte_inconnu_arrete_la_commande(): void
    {
        $this->decor(50);

        [$code] = $this->mesurer(['--user' => (string) Str::uuid()]);

        $this->assertSame(1, $code);
    }
}
