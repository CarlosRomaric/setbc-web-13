<?php

namespace Tests\Feature\Layout;

use Tests\TestCase;

/**
 * ============================================================================
 *  LE GABARIT DE L'ADMINISTRATION NE DÉPEND PLUS DE jsdelivr
 * ============================================================================
 *
 * `resources/views/backend/layouts/app.blade.php` est le gabarit de TOUTES les
 * pages qu'on atteint une fois connecté (plus de 80 vues l'étendent). Il
 * chargeait deux bibliothèques depuis cdn.jsdelivr.net : Select2 (les listes
 * déroulantes avec recherche) et SweetAlert2 (les popups).
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUE CE TEST PROTÈGE
 * ----------------------------------------------------------------------------
 *
 * Le 29/10/2026, en QA : « on n'arrive plus à recharger les délégués — on ouvre
 * le modal, on lance le rechargement, rien ne se passe ». Le code n'avait pas
 * bougé. Le réseau de l'entreprise coupe la connexion vers cdn.jsdelivr.net
 * (net::ERR_CONNECTION_CLOSED dans la console), donc SweetAlert ne se chargeait
 * pas.
 *
 * Pourquoi « rien », et pas un message d'erreur ? Parce que le script de
 * livewire-alert appelle Swal.fire() SANS vérifier que Swal existe : l'erreur
 * reste dans la console. Or dans RechargerDelegue :
 *   - save() ne recharge rien, il demande seulement la popup de confirmation ;
 *   - denied(), le VRAI rechargement, n'est appelé que lorsque cette popup
 *     renvoie « Confirmer ».
 * Pas de popup → pas de confirmation → pas de rechargement. Et comme tous les
 * autres retours de l'écran (« Solde insuffisant », « Api indisponible »,
 * « Rechargement effectué ») passent AUSSI par SweetAlert, l'utilisateur ne voit
 * strictement aucune réaction. Toutes les alertes Livewire de l'administration
 * étaient touchées de la même façon, pas seulement celle-ci.
 *
 * C'est le même défaut que celui des pages publiques du 21/09/2026 (voir
 * Tests\Feature\Auth\AssetsLocauxPagesPubliquesTest) : les copies locales
 * existaient déjà sous public/assets/vendor/, il ne restait qu'à y brancher ce
 * gabarit.
 *
 * ⚠️ PIÈGE DE DIAGNOSTIC : un `curl` vers jsdelivr répond 200 depuis le même
 * poste alors que le navigateur, lui, est coupé. Ne jamais conclure « le CDN est
 * joignable » sur la foi d'un curl : regarder la console du navigateur.
 *
 * ⚠️ CE TEST NE REND PAS LA PAGE : il lit le source du gabarit. Le rendre
 * demanderait un utilisateur connecté, ses rôles, son menu… — rien de tout cela
 * n'a de rapport avec ce qu'on vérifie ici (l'ORIGINE de deux fichiers).
 */
class AssetsLocauxGabaritAdministrationTest extends TestCase
{
    private const GABARIT = 'backend/layouts/app.blade.php';

    // Les mêmes copies que celles des pages publiques : une seule version de
    // chaque bibliothèque dans tout le projet.
    private const SELECT2_CSS = 'assets/vendor/select2-4.1.0-rc.0/css/select2.min.css';
    private const SELECT2_JS = 'assets/vendor/select2-4.1.0-rc.0/js/select2.min.js';
    private const SWEETALERT_JS = 'assets/vendor/sweetalert2-11.7.3/sweetalert2.all.min.js';

    /**
     * ⚠️ cdnjs, code.jquery.com et unpkg.com (IMask) ne sont PAS interdits ici :
     * ils passent aujourd'hui sur le réseau de l'entreprise, et les rapatrier
     * est un chantier à part. Les ajouter à cette liste le jour où ils seront
     * traités.
     */
    private const HOTES_INTERDITS = [
        'cdn.jsdelivr.net',
    ];

    private function source(): string
    {
        $chemin = resource_path('views/' . self::GABARIT);
        $this->assertFileExists($chemin, 'Le gabarit de l\'administration a disparu.');

        return file_get_contents($chemin);
    }

    public function test_le_gabarit_ne_charge_rien_depuis_jsdelivr(): void
    {
        foreach (self::HOTES_INTERDITS as $hote) {
            $this->assertStringNotContainsString(
                $hote,
                $this->source(),
                self::GABARIT . " charge encore une ressource depuis $hote. Ce domaine est bloqué "
                    . "par le réseau de l'entreprise : sans SweetAlert, plus aucune popup Livewire ne "
                    . "s'affiche (et le rechargement des délégués ne part plus). Rapatriez le fichier "
                    . "sous public/assets/vendor/."
            );
        }
    }

    public function test_le_gabarit_reference_select2_et_sweetalert_en_local(): void
    {
        // Le pendant du test précédent : supprimer purement et simplement la
        // balise SweetAlert passerait le test « pas de jsdelivr »… et toutes les
        // popups seraient aussi muettes qu'avant.
        $source = $this->source();

        foreach ([self::SELECT2_CSS, self::SELECT2_JS, self::SWEETALERT_JS] as $chemin) {
            $this->assertStringContainsString(
                "asset('$chemin')",
                $source,
                self::GABARIT . " ne charge plus $chemin depuis public/."
            );
        }
    }

    public function test_chaque_fichier_local_reference_existe_vraiment(): void
    {
        // Un chemin erroné ne lève aucune erreur : le navigateur reçoit un 404
        // et la page est aussi cassée qu'avec le CDN bloqué, sans que rien ne le
        // signale côté serveur.
        preg_match_all("/asset\('(assets\/vendor\/[^']+)'\)/", $this->source(), $trouves);

        $this->assertNotEmpty($trouves[1], 'Le gabarit ne référence aucun fichier de public/assets/vendor/.');

        foreach (array_unique($trouves[1]) as $chemin) {
            $this->assertFileExists(
                public_path($chemin),
                self::GABARIT . " référence $chemin, qui n'existe pas sous public/."
            );
        }
    }

    public function test_la_copie_locale_de_sweetalert_definit_bien_swal(): void
    {
        // On vérifie le CONTENU, pas seulement la présence : un fichier vide, ou
        // une page d'erreur enregistrée à sa place, passerait le test précédent.
        // « Swal » est l'objet global que livewire-alert appelle.
        $contenu = file_get_contents(public_path(self::SWEETALERT_JS));

        $this->assertStringContainsString('Swal', $contenu);
    }
}
