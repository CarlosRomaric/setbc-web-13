<?php

namespace App\Services\Rechargement;

use App\Http\Clients\PushClient;
use App\Models\Rechargement;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  REPRÉSENTER À PANELYS UNE DEMANDE QUI N'Y EST JAMAIS ARRIVÉE
 * ============================================================================
 *
 * La relance rejoue la MÊME demande, pas une nouvelle. Tout ce qui l'identifie
 * est repris de la ligne enregistrée — à commencer par la référence, qui sert de
 * « refpartner » chez Panelys.
 *
 * ⚠️ LA RÉFÉRENCE NE DOIT JAMAIS ÊTRE RÉGÉNÉRÉE. C'est elle qui permet à
 * Panelys de reconnaître un doublon s'il nous arrivait d'envoyer deux fois. En
 * tirer une nouvelle à chaque relance transformerait une protection en
 * compteur : dix relances deviendraient dix approvisionnements possibles.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI LE BARÈME EST RECALCULÉ AVANT DE REJOUER
 * ----------------------------------------------------------------------------
 *
 * Constat de production : une demande n'arrive chez Panelys que si le calcul des
 * frais a rendu un code de barème réel. Rejouer sans ce code, c'est rejouer dans
 * le vide — et comme l'ancien envoi ne disait rien de son échec, l'utilisateur
 * cliquerait sans fin sans que rien ne change.
 *
 * On recalcule donc d'abord. Si la passerelle est toujours muette, la relance
 * s'arrête AVANT l'envoi, la tentative est comptée, et l'utilisateur est informé
 * que le moment est mal choisi — ce qui est une information, pas un échec.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CETTE CLASSE REFUSE DE FAIRE
 * ----------------------------------------------------------------------------
 *
 * Rejouer une demande déjà transmise. C'est le garde-fou central : une double
 * soumission approvisionnerait deux fois la coopérative. Le refus est vérifié
 * ICI, et pas seulement à l'affichage du bouton — un écran peut être rouvert
 * depuis un onglet laissé ouvert, et l'état affiché n'est plus celui de la base.
 */
class RelancerRechargement
{
    public const DEJA_TRANSMISE = 'deja_transmise';
    public const BAREME_INDISPONIBLE = 'bareme_indisponible';
    public const TRANSMISE = 'transmise';
    public const DEMANDEUR_INTROUVABLE = 'demandeur_introuvable';

    /**
     * Rejoue la demande et rend le code de ce qui s'est passé.
     *
     * @return string L'une des constantes de classe.
     */
    public function relancer(Rechargement $rechargement): string
    {
        // ⚠️ RELU DEPUIS LA BASE, PAS DEPUIS L'OBJET REÇU.
        // Entre l'affichage de la liste et le clic, la demande a pu être
        // transmise par ailleurs — une relance concurrente, un rejeu depuis
        // Nova. L'état qui fait foi est celui de la base à l'instant du clic.
        $rechargement->refresh();

        if ($rechargement->push_transmitted) {
            return self::DEJA_TRANSMISE;
        }

        $demandeur = $rechargement->user;

        if (is_null($demandeur) || is_null(optional($demandeur->agribusiness)->pos_id)) {
            return self::DEMANDEUR_INTROUVABLE;
        }

        // Le montant rejoué est celui du DÉPÔT, « supply_amount » — c'est lui
        // que la soumission d'origine envoie, et non « amount ». Les deux sont
        // égaux depuis que les frais sont nuls, mais s'appuyer sur cette égalité
        // serait s'appuyer sur une coïncidence.
        $montant = (string) (int) $rechargement->supply_amount;

        $bareme = $this->recalculerLeBareme($demandeur, $montant);

        $rechargement->push_attempts = (int) $rechargement->push_attempts + 1;
        $rechargement->push_last_attempt_at = now();

        if (! $bareme->estExploitable()) {
            $rechargement->push_fees_code = null;
            $rechargement->save();

            Log::warning('RelancerRechargement — barème toujours indisponible, rien n\'a été envoyé', [
                'rechargement_id' => $rechargement->id,
                'reference' => $rechargement->reference,
                'tentatives' => $rechargement->push_attempts,
            ]);

            return self::BAREME_INDISPONIBLE;
        }

        $reponse = $demandeur->RechargementS3AwsPanelys(
            $this->dto($rechargement, $demandeur)
        );

        $rechargement->push_fees_code = $bareme->feesCode();
        $rechargement->push_transmitted = true;
        $rechargement->push_response = json_encode($reponse);
        $rechargement->save();

        Log::info('RelancerRechargement — demande représentée à PUSH', [
            'rechargement_id' => $rechargement->id,
            'reference' => $rechargement->reference,
            'tentatives' => $rechargement->push_attempts,
        ]);

        return self::TRANSMISE;
    }

    /**
     * Le barème, recalculé sur le numéro de compte virtuel de la coopérative.
     *
     * Le numéro n'est pas conservé sur la demande : il est redemandé à la
     * passerelle, comme le fait le formulaire à son ouverture. Si elle ne le
     * rend pas, le barème sera de toute façon inexploitable — et c'est bien le
     * verdict qu'on cherche.
     */
    private function recalculerLeBareme($demandeur, string $montant): ReponseBareme
    {
        $solde = $demandeur->getSolde();
        $numero = $solde->object[0]->number ?? '';

        return ReponseBareme::depuis($demandeur->fee($montant, $numero));
    }

    /**
     * Le DTO, reconstitué à l'identique de celui de la soumission.
     *
     * ⚠️ IL DOIT RESTER ALIGNÉ SUR CreateRechargement::save(). Rejouer une
     * demande avec une charge utile différente, ce n'est pas la rejouer : c'est
     * en envoyer une autre sous la même référence. L'action Nova existante en
     * donne l'exemple à ne pas suivre — « libelle » en dur, mauvais montant,
     * « origin » absent.
     */
    private function dto(Rechargement $rechargement, $demandeur): string
    {
        $posId = $demandeur->agribusiness->pos_id;
        $senderNumber = $demandeur->username_panelys;
        $refpartner = $rechargement->reference;
        $uridocument = $rechargement->pj;
        $bankAppro = $rechargement->bank;
        $libelle = $this->ribDeLaBanque($rechargement->bank);
        $comment = $rechargement->title;
        $amount = (string) (int) $rechargement->supply_amount;

        return <<<DATA
        {"posId":"$posId",
        "senderNumber":"$senderNumber",
        "refpartner":"$refpartner",
        "uridocument":"$uridocument",
        "channel":"PROVISIONNING_CHANNEL_BANK",
        "channelOption":"$bankAppro",
        "libelle":"$libelle",
        "comment":"$comment",
        "amount":"$amount",
        "origin":"SETBC"
        }
        DATA;
    }

    /**
     * Le RIB de la banque, redemandé à la passerelle.
     *
     * ⚠️ IL N'EST PAS CONSERVÉ EN BASE, et c'est une faiblesse connue de la
     * relance : si la banque a été renommée ou son RIB modifié chez Panelys
     * depuis la demande, on ne retrouvera pas celui d'origine. Une chaîne vide
     * est alors envoyée — exactement ce que faisait la soumission avant qu'on
     * initialise la variable. Conserver le RIB sur la demande réglerait ce
     * point, et c'est la suite logique de ce travail.
     *
     * La liste arrive tantôt en objets, tantôt en tableaux selon le chemin
     * parcouru : les deux accès sont donc gérés, plutôt que de supposer.
     */
    private function ribDeLaBanque(?string $nom): string
    {
        if (empty($nom)) {
            return '';
        }

        $banques = (new PushClient())->listOfBanks();

        foreach ($banques->object ?? [] as $banque) {
            $banque = (array) $banque;

            if (($banque['name'] ?? null) === $nom) {
                return (string) ($banque['rib'] ?? '');
            }
        }

        return '';
    }
}
