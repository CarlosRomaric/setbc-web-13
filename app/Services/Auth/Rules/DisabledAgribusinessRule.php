<?php

namespace App\Services\Auth\Rules;

use App\Models\User;
use App\Services\Auth\LoginDenial;
use App\Services\Auth\LoginRule;
use App\Services\Cooperative\CooperativeNonAgreee;

/**
 * ============================================================================
 *  RÈGLE : LA COOPÉRATIVE DE L'UTILISATEUR EST-ELLE ENCORE ACTIVE ?
 * ============================================================================
 *
 * Un utilisateur peut être rattaché à une coopérative (une « agribusiness »
 * dans le vocabulaire du code). Si cette coopérative est désactivée, alors TOUS
 * ses employés perdent l'accès — même si leur compte personnel, lui, est
 * parfaitement valide.
 *
 * Autrement dit : on ferme la porte de l'entreprise, pas celle du salarié.
 *
 * C'est la PREMIÈRE règle exécutée (voir l'ordre dans AppServiceProvider), et
 * ce n'est pas un hasard : elle est plus « large » que la suivante. Un compte
 * personnel actif dans une coopérative fermée doit être refusé au titre de la
 * coopérative, avec le message qui correspond.
 *
 * ----------------------------------------------------------------------------
 *  L'EXCEPTION : FERMÉE FAUTE D'AGRÉMENT ≠ FERMÉE POUR SANCTION
 * ----------------------------------------------------------------------------
 *
 * Depuis que « cooperatives:aligner-sur-agrements » ferme chaque heure les
 * coopératives que le Conseil n'a pas encore agréées, `status = 0` recouvre
 * deux situations que rien ne distinguait :
 *
 *   - la coopérative attend son agrément. Le Conseil instruit au fil des
 *     semaines : au 31/08/2026, 143 accordés sur 1 971 demandes. Elle rouvrira
 *     peut-être demain. Lui couper le site, c'est lui interdire de consulter la
 *     campagne qu'elle vient de vivre — ses achats, ses soldes, ses planteurs —
 *     et faire croire à un compte supprimé ;
 *
 *   - un agent SETBC l'a fermée pour fraude ou litige. Elle doit rester dehors.
 *
 * On demande donc au miroir des agréments de trancher, et on n'ouvre le site
 * qu'au premier cas. CooperativeNonAgreee échoue fermé : miroir vide, import en
 * panne, campagne non renseignée, et c'est le refus d'avant qui s'applique.
 *
 * ⚠️ CETTE EXCEPTION NE VAUT QUE POUR LE SITE. L'application mobile refuse
 * toujours toute coopérative fermée, sans exception : le contrôle vit dans
 * API\Auth\LoginController et ne consulte pas ce prédicat. Une coopérative sans
 * agrément n'achète pas au bord du champ — c'est très exactement ce que
 * l'alignement cherche à empêcher.
 */
class DisabledAgribusinessRule implements LoginRule
{
    /**
     * ⚠️ « VOTRE COMPTE A ÉTÉ DÉSACTIVÉ » DÉCRIVAIT LA MAUVAISE SITUATION.
     *
     * Depuis l'alignement horaire sur les agréments, la très grande majorité des
     * coopératives fermées le sont parce que le Conseil ne les a pas ENCORE
     * codifiées — 143 agréments accordés sur 1 971 demandes au 31/08/2026 — et
     * non parce qu'on leur a retiré l'accès. L'ancien message leur annonçait une
     * sanction là où il n'y avait qu'une attente, et les renvoyait vers leur
     * propre coopérative, c'est-à-dire vers elles-mêmes.
     *
     * Le nouveau dit ce qui se passe réellement, et vers qui se tourner : le
     * Conseil du Café-Cacao, seul à pouvoir faire avancer la codification.
     *
     * ⚠️ CE TEXTE VIVAIT EN PRODUCTION SANS ÊTRE DANS LE DÉPÔT. Il avait été
     * saisi directement dans ~/public_html sur prodccc : aucune branche ne le
     * portait, et le prochain déploiement l'aurait effacé sans bruit — les tests
     * comparent à cette constante, pas à son contenu, donc rien n'aurait signalé
     * la régression.
     */
    public const MESSAGE = 'Bonjour, votre société est en attente de codification. Votre accès à la plateforme sera rétabli prochainement. Pour toute information, veuillez contacter le Conseil du Café-Cacao.';

    /** @var CooperativeNonAgreee */
    private $nonAgreee;

    public function __construct(CooperativeNonAgreee $nonAgreee)
    {
        $this->nonAgreee = $nonAgreee;
    }

    public function denialFor(User $user): ?LoginDenial
    {
        // Deux vérifications, et l'ordre compte :
        //
        //   1. isset($user->agribusiness) : cet utilisateur a-t-il seulement une
        //      coopérative ? Un administrateur national, par exemple, n'en a
        //      aucune — la relation vaut alors null. Sans ce test, la ligne
        //      suivante planterait avec « Attempt to read property on null ».
        //
        //   2. ->status == 0 : la coopérative existe, mais est-elle désactivée ?
        //      (0 = désactivée, 1 = active.)
        //
        // Ces deux conditions sont liées par « && » : si la première est fausse,
        // PHP n'évalue même pas la seconde. C'est ce qui nous protège du plantage.
        if (isset($user->agribusiness) && $user->agribusiness->status == 0) {
            // Fermée faute d'agrément : le site reste ouvert. Le tableau de bord
            // se repliera sur la campagne précédente (voir Year::enCours()).
            if ($this->nonAgreee->pourUtilisateur($user)) {
                return null;
            }

            return LoginDenial::halting(self::MESSAGE);
        }

        return null;
    }
}
