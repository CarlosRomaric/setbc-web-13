<?php

namespace App\Services\Cooperative;

use App\Models\User;
use App\Services\Ccc\AgrementMiroir;
use Illuminate\Support\Facades\Auth;

/**
 * ============================================================================
 *  « CE COMPTE EST-IL CELUI D'UNE COOPÉRATIVE FERMÉE FAUTE D'AGRÉMENT ? »
 * ============================================================================
 *
 * Une coopérative fermée n'est pas l'autre, et jusqu'ici rien ne les
 * distinguait. `agribusinesses.status = 0` est écrit par DEUX mains :
 *
 *   - cooperatives:aligner-sur-agrements, chaque heure, faute d'agrément du
 *     Conseil pour la campagne. C'est une fermeture ADMINISTRATIVE et
 *     RÉVERSIBLE : le Conseil instruit au fil des semaines, la coopérative
 *     rouvrira peut-être demain ;
 *
 *   - un agent SETBC, pour fraude, litige, décision de justice. C'est une
 *     SANCTION, et elle doit continuer de tout fermer.
 *
 * Le statut seul ne permet pas de les séparer. On le demande donc au miroir des
 * agréments : une coopérative fermée que le Conseil n'a pas agréée relève du
 * premier cas ; une coopérative fermée alors même qu'elle EST agréée ne peut
 * être que le second — l'alignement l'aurait rouverte.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE PRÉDICAT AUTORISE, ET CE QU'IL N'AUTORISE PAS
 * ----------------------------------------------------------------------------
 *
 * Il vaut `true` -> le SITE s'ouvre (DisabledAgribusinessRule laisse passer) et
 * le tableau de bord se replie sur la campagne précédente (Year::enCours()).
 *
 * L'APPLICATION MOBILE, elle, reste fermée dans tous les cas : le contrôle de
 * API\Auth\LoginController ne regarde que le statut et ne consulte jamais ce
 * prédicat. C'est délibéré, et c'est tout l'objet de la manœuvre : une
 * coopérative sans agrément n'achète pas au bord du champ, mais ses gérants
 * doivent pouvoir consulter la campagne qu'ils viennent de vivre.
 *
 * ----------------------------------------------------------------------------
 *  LA DÉROGATION SUIT LA COOPÉRATIVE, MAIS NE PROFITE PAS À TOUS SES COMPTES
 * ----------------------------------------------------------------------------
 *
 * Le statut est porté par la COOPÉRATIVE : sans autre condition, la rouvrir
 * rouvrirait le site à TOUS ses comptes — 6 670 en production, dont 1 721 ADG
 * et 2 058 magasiniers. Or ces deux métiers travaillent sur le terrain et sur
 * l'application mobile ; leur rendre le back-office d'une coopérative qui
 * n'achète pas n'a aucun objet.
 *
 * Seuls les rôles de config('ccc.acces_non_agree.roles_autorises') en
 * bénéficient : les responsables, ceux qui ont une raison de venir consulter la
 * campagne écoulée. 2 867 comptes au lieu de 6 670.
 *
 * ⚠️ Cette liste ne RETIRE rien à personne. Elle ne joue que sur des
 * coopératives FERMÉES, c'est-à-dire là où l'accès est refusé aujourd'hui. Le
 * magasinier d'une coopérative agréée garde exactement l'accès qu'il a.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ IL ÉCHOUE FERMÉ
 * ----------------------------------------------------------------------------
 *
 * Miroir vide, campagne non renseignée, import en panne : le prédicat renvoie
 * `false`, c'est-à-dire le comportement d'AVANT — coopérative fermée, accès
 * refusé. C'est le seul sens acceptable : l'inverse ferait qu'une panne
 * d'import ouvrirait le site à toutes les coopératives fermées, y compris
 * celles qui le sont pour fraude.
 */
final class CooperativeNonAgreee
{
    /** @var AgrementMiroir */
    private $miroir;

    /**
     * Le verdict par utilisateur, mémorisé pour la durée de la requête.
     *
     * @var array<string, bool>
     */
    private $memo = [];

    public function __construct(AgrementMiroir $miroir)
    {
        $this->miroir = $miroir;
    }

    /**
     * Le verdict pour l'utilisateur connecté AU SITE.
     *
     * ⚠️ On interroge explicitement le garde « web », jamais auth() tout court.
     * Sur l'API, auth() désigne le porteur d'un jeton Passport, et le repli sur
     * la campagne précédente y serait dangereux : un achat enregistré depuis le
     * terrain se rattacherait à une campagne close. Le mobile doit continuer de
     * voir la campagne en cours — ou, mieux, ne pas se connecter du tout.
     */
    public function pourSessionWeb(): bool
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $this->pourUtilisateur($user);
    }

    public function pourUtilisateur(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $cle = (string) $user->getKey();

        if (array_key_exists($cle, $this->memo)) {
            return $this->memo[$cle];
        }

        return $this->memo[$cle] = $this->calculer($user);
    }

    private function calculer(User $user): bool
    {
        $cooperative = $user->agribusiness;

        // Pas de coopérative : administrateur national, délégation, comptes
        // d'intégration (panelys, ccc). Rien à faire ici.
        if ($cooperative === null) {
            return false;
        }

        // Coopérative ouverte : la question ne se pose pas. On sort AVANT
        // d'interroger le miroir — c'est le cas de l'immense majorité des
        // pages, et il ne doit rien coûter.
        if ((int) $cooperative->status !== 0) {
            return false;
        }

        // Ce rôle a-t-il seulement droit à la dérogation ?
        //
        // Placé AVANT la lecture du miroir, à dessein : c'est le test le moins
        // cher, et il écarte les trois quarts des comptes — inutile d'aller
        // relire 10 000 lignes d'agréments pour un magasinier qui n'entrera de
        // toute façon pas.
        if (! $this->roleAutorise($user)) {
            return false;
        }

        // Le miroir ne sait rien : on ne décide rien. Voir l'en-tête.
        if (! $this->miroir->renseigne()) {
            return false;
        }

        return ! $this->miroir->estAgree($cooperative->reference);
    }

    /**
     * L'utilisateur porte-t-il l'un des rôles admis à la dérogation ?
     *
     * ⚠️ On ne se sert PAS de $user->hasRole('A', 'B') : ce raccourci du trait
     * UserRoleTrait relit la table role_user À CHAQUE rôle de la liste, soit
     * deux requêtes là où une suffit. La question étant posée à chaque page
     * d'un gérant de coopérative fermée, on lit une fois et on compare.
     */
    private function roleAutorise(User $user): bool
    {
        $autorises = (array) config('ccc.acces_non_agree.roles_autorises', []);

        if ($autorises === []) {
            // Liste vide = aucune dérogation. Encore une fois : échouer fermé.
            return false;
        }

        $portes = $user->roles()->pluck('name')->all();

        return array_intersect($portes, $autorises) !== [];
    }
}
