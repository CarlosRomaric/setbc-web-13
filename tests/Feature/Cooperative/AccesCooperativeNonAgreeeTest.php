<?php

namespace Tests\Feature\Cooperative;

use App\Models\Agribusiness;
use App\Models\CccAgrementState;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Auth\Rules\DisabledAgribusinessRule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA COOPÉRATIVE FERMÉE FAUTE D'AGRÉMENT : SITE OUVERT, MOBILE FERMÉ
 * ============================================================================
 *
 * Trois propriétés sont testées ici, et la troisième est la plus importante :
 *
 *   1. le SITE s'ouvre à la coopérative fermée que le Conseil n'a pas agréée ;
 *   2. son tableau de bord se replie sur la campagne PRÉCÉDENTE ;
 *   3. le MOBILE lui reste fermé, et le site reste fermé à toute coopérative
 *      fermée pour un AUTRE motif — celle que le Conseil a bel et bien agréée,
 *      et qu'un agent SETBC a donc fermée délibérément.
 *
 * Le point 3 est celui qui protège la manœuvre : sans lui, « rouvrir le site aux
 * non agréées » reviendrait à rouvrir le site aux coopératives fermées pour
 * fraude.
 */
class AccesCooperativeNonAgreeeTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'secret123';
    private const CAMPAGNE = 2026;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ccc.campagne' => self::CAMPAGNE]);
    }

    // ------------------------------------------------------------------ outils

    private function cooperative(string $reference, int $status): Agribusiness
    {
        return Agribusiness::factory()->create([
            'reference' => $reference,
            'status' => $status,
        ]);
    }

    /**
     * Un gérant : le rôle admis à la dérogation.
     *
     * Le rôle n'est pas un détail de mise en scène. Depuis que la dérogation est
     * réservée à config('ccc.acces_non_agree.roles_autorises'), un utilisateur
     * sans rôle serait refusé pour CE motif, et les cas ci-dessous passeraient
     * au vert sans rien prouver de ce qu'ils annoncent.
     */
    private function utilisateur(Agribusiness $coop, string $role = 'ADMIN. COOPERATIVE'): User
    {
        $user = User::factory()->create([
            'password' => Hash::make(self::PASSWORD),
            'is_active' => 1,
            'first_activation' => 0,
            'agribusiness_id' => $coop->id,
        ]);

        $this->donnerRole($user, $role);

        return $user;
    }

    /** Une ligne de miroir portant un agrément ACCORDÉ (date_agrement renseignée). */
    private function agrementAccorde(string $reference): void
    {
        CccAgrementState::create([
            'agrement_id' => self::CAMPAGNE . '-' . $reference . '-2025',
            'code_op' => $reference,
            'cam_code' => self::CAMPAGNE,
            'date_agrement' => now(),
            'etat' => CccAgrementState::ETAT_AMORCE,
        ]);
    }

    /**
     * Cette référence a DÉPOSÉ sa demande, le Conseil ne l'a pas instruite.
     *
     * ⚠️ Une ligne sans `date_agrement` ne suffit PAS à rendre le miroir
     * « renseigné » : un miroir qui ne contient que des demandes en attente est
     * indiscernable d'un import en panne. On y ajoute donc toujours un agrément
     * accordé au nom d'une AUTRE coopérative — c'est la situation réelle, où
     * 143 agréments sur 1 971 demandes étaient accordés au 31/08/2026.
     *
     * C'est exactement ce que test_un_miroir_vide_ne_rouvre_rien vérifie en
     * creux, en n'appelant pas cette méthode.
     */
    private function demandeSansAgrement(string $reference): void
    {
        CccAgrementState::create([
            'agrement_id' => self::CAMPAGNE . '-' . $reference . '-0000',
            'code_op' => $reference,
            'cam_code' => self::CAMPAGNE,
            'date_agrement' => null,
            'etat' => CccAgrementState::ETAT_IGNORE,
        ]);

        $this->agrementAccorde('SC099' . substr($reference, -3));
    }

    private function connexionSite(User $user)
    {
        return $this->post(route('backend.auth.login'), [
            'login' => $user->username,
            'password' => self::PASSWORD,
        ]);
    }

    private function connexionMobile(User $user)
    {
        return $this->withHeader('version-app', 'V 1.17.0')
            ->postJson('/api/v1/login', [
                'login' => $user->username,
                'password' => self::PASSWORD,
            ]);
    }

    private function donnerRole(User $user, string $role): void
    {
        DB::table('role_user')->insert([
            'role_id' => Role::firstOrCreate(['name' => $role])->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------- la connexion au site

    public function test_la_cooperative_fermee_faute_d_agrement_entre_sur_le_site(): void
    {
        $coop = $this->cooperative('SC900001', 0);
        $this->demandeSansAgrement('SC900001');

        $this->connexionSite($this->utilisateur($coop))
            ->assertRedirect(route('backend.dashboard'));

        $this->assertAuthenticated();
    }

    /**
     * Le cas qui protège tout le reste : cette coopérative EST agréée et
     * pourtant fermée. L'alignement horaire l'aurait rouverte ; si elle est
     * fermée, c'est qu'un humain l'a voulu. Elle reste dehors.
     */
    public function test_la_cooperative_fermee_alors_qu_elle_est_agreee_reste_refusee(): void
    {
        $coop = $this->cooperative('SC900003', 0);
        $this->agrementAccorde('SC900003');

        $this->connexionSite($this->utilisateur($coop))
            ->assertSessionHas('status', 'error')
            ->assertSessionHas('message', DisabledAgribusinessRule::MESSAGE);

        $this->assertGuest();
    }

    /**
     * Miroir vide = import en panne, JAMAIS « personne n'est agréé ». On échoue
     * fermé : c'est le refus d'avant qui s'applique.
     */
    public function test_un_miroir_vide_ne_rouvre_rien(): void
    {
        $coop = $this->cooperative('SC900004', 0);

        $this->connexionSite($this->utilisateur($coop))
            ->assertSessionHas('status', 'error');

        $this->assertGuest();
    }

    /** Même garde-fou quand personne n'a renseigné la campagne du Conseil. */
    public function test_sans_campagne_configuree_rien_ne_rouvre(): void
    {
        config(['ccc.campagne' => null]);

        $coop = $this->cooperative('SC900005', 0);
        $this->demandeSansAgrement('SC900005');

        $this->connexionSite($this->utilisateur($coop))
            ->assertSessionHas('status', 'error');

        $this->assertGuest();
    }

    // --------------------------------------------------------- le mobile reste clos

    public function test_le_mobile_refuse_la_cooperative_non_agreee(): void
    {
        $coop = $this->cooperative('SC900006', 0);
        $this->demandeSansAgrement('SC900006');

        $user = $this->utilisateur($coop, 'DELEGUE');

        $this->connexionMobile($user)
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    // ------------------------------------- la dérogation ne vaut que pour certains rôles

    /**
     * L'ADG et le MAGASINIER travaillent sur le terrain. La coopérative est
     * fermée, elle n'achète pas : leur rendre le back-office n'a aucun objet.
     *
     * En production ces deux rôles pèsent 3 779 comptes sur les 6 670 que la
     * dérogation aurait sinon rouverts — c'est la majorité, pas un cas limite.
     *
     * @dataProvider rolesSansDerogation
     */
    public function test_les_roles_de_terrain_n_ont_pas_droit_a_la_derogation(string $role): void
    {
        $coop = $this->cooperative('SC900011', 0);
        $this->demandeSansAgrement('SC900011');

        $this->connexionSite($this->utilisateur($coop, $role))
            ->assertSessionHas('status', 'error')
            ->assertSessionHas('message', DisabledAgribusinessRule::MESSAGE);

        $this->assertGuest();
    }

    /** @return array<string, array<int, string>> */
    public function rolesSansDerogation(): array
    {
        return [
            'ADG' => ['ADG'],
            'MAGASINIER' => ['MAGASINIER'],
            // Un compte du Conseil rattaché par erreur à une coopérative : la
            // dérogation ne doit pas le concerner non plus. Il en existe un en
            // production (SC060001).
            'ADMINISTRATEUR' => ['ADMINISTRATEUR'],
        ];
    }

    public function test_le_superviseur_de_cooperative_a_droit_a_la_derogation(): void
    {
        $coop = $this->cooperative('SC900012', 0);
        $this->demandeSansAgrement('SC900012');

        $this->connexionSite($this->utilisateur($coop, 'ADMIN. COOPERATIVE SUPERVISEUR'))
            ->assertRedirect(route('backend.dashboard'));

        $this->assertAuthenticated();
    }

    /**
     * Un gérant qui porte AUSSI un rôle de terrain reste dehors.
     *
     * hasRole() répond « oui » dès qu'un seul rôle correspond : ForbiddenRoleRule
     * le refuse donc, et la dérogation n'y change rien — elle ne dispense
     * d'aucune autre règle. Un tel compte existe en production.
     */
    public function test_un_gerant_qui_est_aussi_delegue_reste_refuse(): void
    {
        $coop = $this->cooperative('SC900013', 0);
        $this->demandeSansAgrement('SC900013');

        $user = $this->utilisateur($coop);
        $this->donnerRole($user, 'DELEGUE');

        $this->connexionSite($user)->assertSessionHas('status', 'error');

        $this->assertGuest();
    }

    /** Une liste blanche vide n'ouvre rien : encore une fois, on échoue fermé. */
    public function test_une_liste_blanche_vide_ne_rouvre_rien(): void
    {
        config(['ccc.acces_non_agree.roles_autorises' => []]);

        $coop = $this->cooperative('SC900014', 0);
        $this->demandeSansAgrement('SC900014');

        $this->connexionSite($this->utilisateur($coop))
            ->assertSessionHas('status', 'error');

        $this->assertGuest();
    }

    // ------------------------------------------------------- la campagne affichée

    /**
     * Les campagnes que Year::enCours() rend, en chaînes.
     *
     * pluck('id') renvoie des LazyUuidFromString, qu'assertSame oppose à la
     * chaîne d'un `$year->id`. Le même piège est déjà signalé dans LoginTest.
     *
     * @return array<int, string>
     */
    private function campagnesVues(Speculation $speculation): array
    {
        return Year::enCours()
            ->where('speculation_id', $speculation->id)
            ->pluck('id')
            ->map(function ($id) {
                return (string) $id;
            })
            ->all();
    }

    /**
     * @return array{0: Year, 1: Year, 2: Speculation}
     */
    private function deuxCampagnes(): array
    {
        $speculation = Speculation::factory()->create();

        $precedente = Year::factory()->past()->forSpeculation($speculation)->create([
            'name' => 'Campagne principale 2025-2026',
            'year_start_at' => '2025-09-01',
        ]);

        $enCours = Year::factory()->current()->forSpeculation($speculation)->create([
            'name' => 'Campagne principale 2026-2027',
            'year_start_at' => '2026-09-01',
        ]);

        return [$precedente, $enCours, $speculation];
    }

    public function test_l_utilisateur_non_agree_voit_la_campagne_precedente(): void
    {
        [$precedente, , $speculation] = $this->deuxCampagnes();

        $coop = $this->cooperative('SC900007', 0);
        $this->demandeSansAgrement('SC900007');

        $this->actingAs($this->utilisateur($coop));
        $this->assertSame(
            [(string) $precedente->id],
            $this->campagnesVues($speculation)
        );
    }

    public function test_l_utilisateur_d_une_cooperative_ouverte_voit_la_campagne_en_cours(): void
    {
        [, $enCours, $speculation] = $this->deuxCampagnes();

        $coop = $this->cooperative('SC900008', 1);
        $this->agrementAccorde('SC900008');

        $this->actingAs($this->utilisateur($coop));

        $this->assertSame(
            [(string) $enCours->id],
            $this->campagnesVues($speculation)
        );
    }

    /**
     * Le repli ne doit JAMAIS déborder sur l'API : un achat enregistré au bord
     * du champ se rattacherait à une campagne close. CooperativeNonAgreee
     * n'interroge que le garde « web » ; on le vérifie en authentifiant
     * l'utilisateur sur le garde « api ».
     */
    public function test_le_repli_ne_touche_pas_le_garde_api(): void
    {
        [, $enCours, $speculation] = $this->deuxCampagnes();

        $coop = $this->cooperative('SC900009', 0);
        $this->demandeSansAgrement('SC900009');

        $this->actingAs($this->utilisateur($coop), 'api');

        $this->assertSame(
            [(string) $enCours->id],
            $this->campagnesVues($speculation)
        );
    }

    /** Sans personne de connecté (cron, file d'attente), rien ne se replie. */
    public function test_hors_session_web_la_campagne_en_cours_est_inchangee(): void
    {
        [, $enCours, $speculation] = $this->deuxCampagnes();

        $this->cooperative('SC900010', 0);
        $this->demandeSansAgrement('SC900010');

        $this->assertSame(
            [(string) $enCours->id],
            $this->campagnesVues($speculation)
        );
    }
}
