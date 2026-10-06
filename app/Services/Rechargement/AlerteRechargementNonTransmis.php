<?php

namespace App\Services\Rechargement;

use App\Mail\RechargementNonTransmisMail;
use App\Models\Rechargement;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * ============================================================================
 *  PRÉVENIR CELUI QUI A FAIT LA DEMANDE QU'ELLE N'EST PAS PARTIE
 * ============================================================================
 *
 * Une demande non transmise ne se voit nulle part une fois la fenêtre fermée.
 * Cet email est donc le seul lien entre l'incident et la personne qui peut y
 * remédier. S'il ne part pas, la demande dort dans l'historique.
 *
 * ----------------------------------------------------------------------------
 *  À QUI ÉCRIT-ON
 * ----------------------------------------------------------------------------
 *
 * Au DEMANDEUR, c'est-à-dire à l'utilisateur qui a soumis le formulaire. En
 * pratique, c'est le responsable de la coopérative — l'utilisateur de type
 * « COOPERATIVE ».
 *
 * Mais « en pratique » n'est pas « toujours », et un email d'alerte qui ne part
 * pas est pire qu'une alerte absente : il donne l'illusion d'un filet. D'où le
 * repli en cascade :
 *
 *   1. l'email du demandeur ;
 *   2. à défaut, les responsables de la coopérative (COOPERATIVE et
 *      COOPERATIVE-SUPERVISEUR) ;
 *   3. à défaut, l'adresse de la coopérative elle-même.
 *
 * ⚠️ LE REPLI N'EST PAS UN CUMUL. On n'écrit pas aux trois : on prend le premier
 * niveau qui donne une adresse. Un rechargement est une opération financière, et
 * l'élargir à toute la coopérative parce que le demandeur n'a pas d'email
 * reviendrait à diffuser un montant à des gens qui n'ont pas à le connaître.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE CLASSE EXISTE PLUTÔT QU'UN BLOC DANS LE COMPOSANT
 * ----------------------------------------------------------------------------
 *
 * Parce que save() n'est pas testable : il ouvre une connexion S3 réelle, avec
 * des identifiants écrits en dur. Tant que ce n'est pas démêlé, tout ce qui vit
 * dans save() est hors de portée des tests. Sorti de là, l'envoi se vérifie
 * seul — et il sera réutilisé tel quel par le bouton de relance.
 */
class AlerteRechargementNonTransmis
{
    /**
     * Les profils qui portent la responsabilité d'une coopérative.
     *
     * ⚠️ « COOPERATIVE-SUPERVISEUR » FAIT PARTIE DU LOT. C'est le profil des
     * coopératives à plusieurs responsables ; l'oublier priverait d'alerte
     * précisément les structures les plus grosses, donc celles dont les
     * rechargements pèsent le plus.
     */
    private const PROFILS_RESPONSABLES = ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR'];

    /**
     * Envoie l'alerte, et ne fait jamais échouer l'appelant.
     *
     * ⚠️ L'ENVOI EST ENTOURÉ D'UN try/catch, ET CE N'EST PAS DE LA PARESSE.
     * Cette méthode est appelée APRÈS que la demande a été enregistrée. Si le
     * serveur de messagerie est injoignable, laisser l'exception remonter
     * afficherait une erreur à l'utilisateur pour une demande pourtant bien
     * enregistrée — il la ressaisirait, et créerait le doublon qu'on cherche à
     * éviter. L'échec est tracé, pas propagé.
     */
    public function envoyer(Rechargement $rechargement): void
    {
        $destinataires = $this->destinataires($rechargement);

        if (empty($destinataires)) {
            Log::warning('AlerteRechargementNonTransmis — aucun destinataire joignable', [
                'rechargement_id' => $rechargement->id,
                'reference' => $rechargement->reference,
                'user_id' => $rechargement->user_id,
            ]);

            return;
        }

        try {
            Mail::to($destinataires)->send(new RechargementNonTransmisMail($rechargement));
        } catch (\Throwable $e) {
            Log::error("AlerteRechargementNonTransmis — envoi impossible : {$e->getMessage()}", [
                'rechargement_id' => $rechargement->id,
                'reference' => $rechargement->reference,
                'destinataires' => $destinataires,
            ]);
        }
    }

    /**
     * Le premier niveau de la cascade qui donne au moins une adresse.
     *
     * @return array<int, string>
     */
    private function destinataires(Rechargement $rechargement): array
    {
        $demandeur = $rechargement->user;

        // 1. Le demandeur lui-même : c'est lui qui attend la réponse.
        $adresse = $this->adresseValide(optional($demandeur)->email);

        if ($adresse !== null) {
            return [$adresse];
        }

        $cooperative = optional($demandeur)->agribusiness;

        if (is_null($cooperative)) {
            return [];
        }

        // 2. Les responsables de la coopérative.
        $responsables = User::where('agribusiness_id', $cooperative->id)
            ->whereIn('type', self::PROFILS_RESPONSABLES)
            ->pluck('email')
            ->map(fn ($email) => $this->adresseValide($email))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (! empty($responsables)) {
            return $responsables;
        }

        // 3. L'adresse de la coopérative, en dernier recours.
        $adresse = $this->adresseValide($cooperative->email);

        return $adresse !== null ? [$adresse] : [];
    }

    /**
     * Une adresse exploitable, ou null.
     *
     * ⚠️ ON VALIDE LA FORME. La colonne « email » est remplie à la main depuis
     * l'administration : on y trouve des chaînes vides, des espaces et des
     * saisies approximatives. Donner une adresse malformée au transport ferait
     * lever une exception qui emporterait TOUS les destinataires du même envoi,
     * y compris ceux dont l'adresse était bonne.
     */
    private function adresseValide(?string $email): ?string
    {
        $email = trim((string) $email);

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $email;
    }
}
