<?php

namespace Tests\Feature\Nova;

use App\Models\User as UserModel;
use App\Nova\DepotVente;
use App\Nova\MonitoringActivity;
use App\Nova\Storage;
use App\Nova\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Http\Requests\NovaRequest;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES LIENS « COOPÉRATIVE » DE NOVA NE DOIVENT PLUS S'EFFACER EN SILENCE
 * ============================================================================
 *
 * 🐞 LE DÉFAUT PROTÉGÉ ICI. Un champ BelongsTo de Nova SANS « searchable() »
 * affiche une liste déroulante qui charge TOUTE la table liée avant de retenir
 * la valeur actuelle. Un enregistrement envoyé avant la fin de ce chargement
 * part VIDE, et un champ « nullable() » l'accepte : la coopérative passe à NULL,
 * sans erreur ni message.
 *
 * En PROD, le journal Nova (action_events) en compte 23 sur des fiches
 * utilisateur entre juillet 2025 et octobre 2026, presque toutes lors d'un
 * changement de mot de passe par le support. Les directeurs concernés voyaient
 * ensuite des listes de producteurs et des extractions vides.
 *
 * Ce qui est vérifié :
 *
 *   1. les champs exposés sont en mode recherche (VERROU 1) — un retrait de
 *      « searchable() » rouvrirait la course sans que rien ne casse à l'écran ;
 *   2. pour un profil rattaché à une coopérative, une coopérative VIDE est
 *      refusée côté serveur (VERROU 2) — le navigateur n'est pas une garantie ;
 *   3. les profils nationaux et régionaux (CONSEIL, DELEGATION) restent
 *      enregistrables sans coopérative — le verrou ne doit pas les bloquer ;
 *   4. une coopérative renseignée passe, pour tous les profils.
 *
 * ⚠️ Ces tests ne touchent PAS la base : ils lisent la définition des champs et
 * appliquent leurs règles de validation. Le comportement JavaScript de Nova
 * (la course elle-même) n'est pas rejouable en PHPUnit ; c'est pour cela que
 * le verrou serveur existe et qu'il est testé.
 */
class NovaLiensCooperativeTest extends TestCase
{
    /**
     * Une requête Nova d'enregistrement de fiche utilisateur, telle que le
     * formulaire l'envoie : le type du compte et la coopérative choisie.
     *
     * ⚠️ La règle lit le type DANS LA REQUÊTE, pas sur le modèle : c'est le
     * type saisi dans le formulaire qui compte, y compris s'il vient d'être
     * modifié dans le même enregistrement.
     */
    private function requete(?string $type, string $cooperative): NovaRequest
    {
        return NovaRequest::create('/nova-api/users/1', 'PUT', [
            'type' => $type,
            'agribusiness' => $cooperative,
        ]);
    }

    /** Le champ BelongsTo d'attribut donné, dans les champs d'une ressource. */
    private function champ($ressource, NovaRequest $requete, string $attribut): BelongsTo
    {
        $champ = collect($ressource->fields($requete))->first(
            fn ($f) => $f instanceof BelongsTo && $f->attribute === $attribut
        );

        $this->assertNotNull($champ, "Le champ BelongsTo « {$attribut} » est introuvable.");

        return $champ;
    }

    /**
     * Vrai si la valeur passe les règles d'enregistrement du champ.
     *
     * ⚠️ POURQUOI PAS « $champ->getUpdateRules() ». Pour un BelongsTo, Nova y
     * ajoute une règle « Relatable » qui interroge la ressource de la ROUTE
     * (/nova-api/users/{id}) : hors d'une vraie requête HTTP, elle répond 404.
     * Elle vérifie que la coopérative EXISTE, ce qui n'est pas notre sujet.
     *
     * On reconstruit donc ce que BelongsTo::getRules() fusionne réellement :
     * « nullable » (posé par ->nullable()) + nos règles (`$champ->rules`).
     * C'est précisément la combinaison qui compte : « required_if » est une
     * règle IMPLICITE, évaluée même quand « nullable » est présent et la valeur
     * vide. Sans ce caractère implicite, le verrou ne verrouillerait rien.
     */
    private function accepte(?string $type, string $cooperative): bool
    {
        $requete = $this->requete($type, $cooperative);
        $champ = $this->champ(new User(new UserModel()), $requete, 'agribusiness');

        $regles = array_merge(['nullable'], (array) $champ->rules);

        return Validator::make($requete->all(), ['agribusiness' => $regles])->passes();
    }

    /** @test */
    public function les_liens_vers_les_grosses_tables_sont_en_mode_recherche()
    {
        $requete = $this->requete('DELEGUE', '');

        // [ressource, attribut] : chaque lien nullable vers une table volumineuse
        // (coopératives, achats) qu'un formulaire Nova permet de modifier.
        $liens = [
            [new User(new UserModel()), 'agribusiness'],
            [new Storage(new \App\Models\Storage()), 'agribusiness'],
            [new DepotVente(new \App\Models\Depotvente()), 'agribusiness'],
            [new DepotVente(new \App\Models\Depotvente()), 'purchase'],
            [new MonitoringActivity(new \App\Models\MonitoringActivity()), 'agribusiness'],
        ];

        foreach ($liens as [$ressource, $attribut]) {
            $this->assertTrue(
                $this->champ($ressource, $requete, $attribut)->searchable,
                get_class($ressource) . " : le lien « {$attribut} » doit rester searchable(), "
                    . 'sinon un enregistrement rapide l\'efface en silence.'
            );
        }
    }

    /** @test */
    public function une_cooperative_vide_est_refusee_pour_les_profils_rattaches()
    {
        foreach (UserModel::TYPES_RATTACHES_A_UNE_COOPERATIVE as $type) {
            $this->assertFalse(
                $this->accepte($type, ''),
                "Un compte {$type} ne doit pas pouvoir être enregistré sans coopérative."
            );
        }
    }

    /** @test */
    public function les_profils_nationaux_et_regionaux_restent_enregistrables_sans_cooperative()
    {
        foreach (['CONSEIL', 'DELEGATION', 'AUTRES', 'PANELYS'] as $type) {
            $this->assertTrue(
                $this->accepte($type, ''),
                "Un compte {$type} n'a pas de coopérative : le verrou ne doit pas le bloquer."
            );
        }
    }

    /** @test */
    public function une_cooperative_renseignee_passe_pour_tous_les_profils()
    {
        // La valeur n'a pas à exister en base : seule la règle « requise » est
        // en jeu ici, et Nova vérifie l'existence de son côté au moment de
        // l'enregistrement.
        foreach (array_merge(UserModel::TYPES_RATTACHES_A_UNE_COOPERATIVE, ['CONSEIL']) as $type) {
            $this->assertTrue(
                $this->accepte($type, '0ffd56a1-e28f-467f-b51b-9fb224eb5b2a'),
                "Un compte {$type} avec une coopérative doit être accepté."
            );
        }
    }
}
