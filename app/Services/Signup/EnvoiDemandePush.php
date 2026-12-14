<?php

namespace App\Services\Signup;

use App\Models\AgribusinessSign;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  ENVOI D'UNE DEMANDE DE COOPÉRATIVE À PANELYS (« initCoopCreation »)
 * ============================================================================
 *
 * Le seul endroit qui construit et envoie cette demande. Le formulaire, l'API
 * historique /register, la reprise des agréments du Conseil et l'action Nova
 * « Replay Creation Cooperative » passent tous par ici.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE CLASSE EXISTE
 * ----------------------------------------------------------------------------
 *
 * Avant elle, il y avait deux envois :
 *
 *   - le formulaire construisait le JSON PAR CONCATÉNATION DE CHAÎNES, sans
 *     échappement, et l'envoyait en cURL sans regarder la réponse. Un nom
 *     saisi avec des guillemets (« "N'TECLEFE" », SC061320, novembre 2026)
 *     produisait un JSON invalide : Panelys refusait, et personne ne le savait ;
 *   - l'action Nova construisait un tableau PHP (JSON correct), mais annonçait
 *     « Replay réussi » dès que Panelys répondait quoi que ce soit, refus compris.
 *
 * Le corps envoyé suit le DTO PUSH CreateCoopDTO : 23 champs, tous des String.
 * photoPieceIdentite en fait partie : l'objet pca/gerant part donc sérialisé en
 * chaîne JSON (comme dans le formulaire historique), pas en objet.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE LA CLASSE GARANTIT
 * ----------------------------------------------------------------------------
 *
 *   - elle ne lève jamais d'exception : la demande est déjà écrite en base, un
 *     Panelys injoignable ne doit pas la faire perdre (voir
 *     CooperativeSignupService::pousserVersPanelys) ;
 *   - elle dit TOUJOURS ce que Panelys a répondu (ReponsePush) et le journalise :
 *     en erreur si Panelys n'a pas accepté, pour qu'un refus ne passe plus
 *     inaperçu ;
 *   - elle passe par la façade Http : Telescope enregistre l'appel (sauf depuis
 *     Nova, dont les requêtes sont ignorées par Telescope) et les tests peuvent
 *     l'intercepter avec Http::fake().
 */
class EnvoiDemandePush
{
    /** Au-delà, Panelys est considéré comme injoignable. */
    private const DELAI_SECONDES = 60;

    public function envoyer(AgribusinessSign $demande): ReponsePush
    {
        $corps = $this->corps($demande);
        $contexte = ['matricule' => $demande->matricule, 'demande_id' => $demande->id];

        try {
            $reponse = Http::withToken((string) $this->jeton())
                ->acceptJson()
                ->timeout(self::DELAI_SECONDES)
                ->post(rtrim((string) config('panelys-push.host'), '/').'/api/initCoopCreation', $corps);

            $resultat = ReponsePush::depuisReponse($reponse->status(), $reponse->body());
        } catch (\Throwable $e) {
            $resultat = ReponsePush::injoignable($e->getMessage());
        }

        $contexte += [
            'http' => $resultat->statutHttp,
            'reponse' => $resultat->corps,
        ];

        if ($resultat->acceptee) {
            Log::info('Demande coopérative : acceptée par Panelys (initCoopCreation)', $contexte);
        } else {
            Log::error('Demande coopérative : NON acceptée par Panelys (initCoopCreation)', $contexte + [
                'motif' => $resultat->message,
                'envoye' => $corps,
            ]);
        }

        return $resultat;
    }

    /**
     * Le corps JSON attendu par Panelys.
     *
     * Les correspondances bizarres (contactLastname ← prénom, city ← area…) sont
     * celles que Panelys reçoit depuis toujours : on ne les « corrige » pas sans
     * accord de Panelys.
     *
     * @return array<string, mixed>
     */
    public function corps(AgribusinessSign $demande): array
    {
        $stockage = url('/storage').'/';

        return [
            'name' => (string) $demande->name,
            'matriculeCooperative' => (string) $demande->matricule,
            'sigle' => (string) $demande->sigle,
            'contactLastname' => (string) $demande->managerfistname,
            'contactFirstname' => (string) $demande->managerlastname,
            'contact' => trim((string) $demande->phone_pca),
            'address' => (string) $demande->address,
            'area' => (string) $demande->area,
            'city' => (string) $demande->area,
            'postalCode' => '00225',
            'email' => (string) $demande->email,
            'photoCommercialRegister' => $stockage.$demande->photo_commercial_register,
            'photoDFE' => $stockage.$demande->photo_dfe,
            // Le DTO PUSH (CreateCoopDTO) déclare ce champ en String : l'objet
            // pca/gerant est donc envoyé sérialisé en chaîne JSON, comme le
            // faisait le formulaire historique. Un objet JSON serait refusé.
            'photoPieceIdentite' => json_encode([
                'pca' => [
                    'recto' => $stockage.$demande->picture_front_identity_document_pca,
                    'verso' => $stockage.$demande->picture_back_identity_document_pca,
                ],
                'gerant' => [
                    'recto' => $stockage.$demande->picture_front_identity_document_manager,
                    'verso' => $stockage.$demande->picture_back_identity_document_manager,
                ],
                // UTF-8 invalide remplacé plutôt qu'un json_encode à false.
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'photoProfil' => $stockage.$demande->portrait_photo_manager,
            'fullName' => $demande->managerfistname.' '.$demande->managerlastname,
            'lastname' => (string) $demande->managerlastname,
            'firstname' => (string) $demande->managerfistname,
            'contactDelegue' => str_replace(' ', '', (string) $demande->phone),
            'emailDelegue' => (string) $demande->email,
            'cityDelegue' => (string) $demande->city,
            'delegueBirthdate' => '',
            'delegueBirthplace' => '',
        ];
    }

    /** Jeton Panelys (mis en cache dans Redis par User::token). */
    protected function jeton()
    {
        return (new User)->token();
    }
}
