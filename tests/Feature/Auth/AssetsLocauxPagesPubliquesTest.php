<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

/**
 * ============================================================================
 *  LES PAGES PUBLIQUES NE DÉPENDENT PLUS DE jsdelivr
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUE CE TEST PROTÈGE
 * ----------------------------------------------------------------------------
 *
 * Le 21/09/2026, `/inscription` s'affichait en HTML brut sur le réseau de
 * l'entreprise : titres non stylés, champs collés à gauche, aucune grille. Le
 * serveur n'y était pour rien. La console montrait cinq requêtes en
 * `net::ERR_CONNECTION_CLOSED` vers `cdn.jsdelivr.net` — Bootstrap, Select2 et
 * SweetAlert2. Le réseau coupe la connexion TLS vers ce domaine. En changeant de
 * connexion, la page redevenait normale.
 *
 * Sans Bootstrap, il ne reste aucune mise en page : la panne est totale, pas
 * cosmétique.
 *
 * ⚠️ ET `/login` AVAIT EXACTEMENT LE MÊME DÉFAUT — même fichier Bootstrap, même
 * domaine bloqué. C'est ce qui a fait élargir ce test : le périmètre utile n'est
 * pas « le formulaire d'inscription » mais **toutes les pages qu'on atteint sans
 * être connecté**. Ce sont elles qu'un utilisateur rencontre avant d'avoir un
 * compte, donc depuis n'importe quel réseau, et une page de connexion cassée
 * ferme l'application à tout le monde.
 *
 * Les fichiers sont désormais servis par l'application
 * (`public/assets/vendor/`, voir son README pour la provenance et les
 * empreintes SHA-384).
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN TEST, ET PAS SEULEMENT UN COMMENTAIRE
 * ----------------------------------------------------------------------------
 *
 * Parce que la régression est invisible pour celui qui l'introduit. Copier une
 * balise `<script>` depuis la documentation d'une bibliothèque est le geste le
 * plus naturel du monde, et sur le poste d'un développeur — souvent hors du
 * réseau filtré — la page continuera de s'afficher parfaitement. Le défaut
 * n'apparaîtrait qu'en QA, ou chez une coopérative.
 *
 * ⚠️ CE TEST NE REND PAS LES PAGES : il lit le source des vues. Les rendre
 * demanderait une session, des campagnes ouvertes et un formulaire d'inscription
 * ouvert — trois conditions qui n'ont rien à voir avec ce qu'on vérifie ici, et
 * qui rendraient le test fragile pour de mauvaises raisons.
 */
class AssetsLocauxPagesPubliquesTest extends TestCase
{
    private const BOOTSTRAP = 'assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css';
    private const SELECT2_CSS = 'assets/vendor/select2-4.1.0-rc.0/css/select2.min.css';
    private const SELECT2_JS = 'assets/vendor/select2-4.1.0-rc.0/js/select2.min.js';
    private const SWEETALERT_CSS = 'assets/vendor/sweetalert2-11.7.3/sweetalert2.min.css';
    private const SWEETALERT_JS = 'assets/vendor/sweetalert2-11.7.3/sweetalert2.all.min.js';

    /**
     * Les pages accessibles SANS authentification, et ce que chacune doit
     * trouver en local.
     *
     * La liste est volontairement écrite vue par vue : les quatre premières ne
     * chargent que Bootstrap, les deux formulaires d'inscription y ajoutent
     * Select2 et SweetAlert2. Un tableau commun aurait exigé de toutes les
     * pages ce dont seules deux ont besoin.
     *
     * ⚠️ `sign-up.blade.php` N'EST PAS DANS CETTE LISTE, bien qu'elle charge
     * encore jsdelivr. Ses deux routes sont commentées, et la vue appelle
     * elle-même `route('backend.auth.sign-up')` — un nom qui n'existe plus,
     * donc elle lèverait une exception si on l'affichait. C'est l'ancêtre des
     * vues en deux étapes : du code mort, à supprimer plutôt qu'à maintenir.
     * L'inscrire ici laisserait croire qu'elle compte.
     */
    private const PAGES = [
        'backend/auth/login.blade.php' => [self::BOOTSTRAP],
        'backend/auth/forget.blade.php' => [self::BOOTSTRAP],
        'backend/auth/changePassword.blade.php' => [self::BOOTSTRAP],
        'backend/auth/signup-unavailable.blade.php' => [self::BOOTSTRAP],
        'backend/auth/signup-step-1.blade.php' => [
            self::BOOTSTRAP, self::SELECT2_CSS, self::SELECT2_JS,
            self::SWEETALERT_CSS, self::SWEETALERT_JS,
        ],
        'backend/auth/signup-step-2.blade.php' => [
            self::BOOTSTRAP, self::SELECT2_CSS, self::SELECT2_JS,
            self::SWEETALERT_CSS, self::SWEETALERT_JS,
        ],
    ];

    /**
     * Les hôtes tiers interdits sur ces pages.
     *
     * ⚠️ `www.google.com` N'Y EST PAS, et c'est délibéré : reCAPTCHA ne peut
     * pas être hébergé par nos soins. Si le filtrage réseau s'étend un jour à
     * Google, le formulaire d'inscription cessera d'être soumettable et aucun
     * correctif de code n'y changera rien.
     *
     * `cdnjs.cloudflare.com`, `code.jquery.com` et `fonts.googleapis.com` n'y
     * sont pas non plus : ils passent aujourd'hui, et les rapatrier est un
     * chantier à part. Les ajouter ici le jour où ils seront traités.
     */
    private const HOTES_INTERDITS = [
        'cdn.jsdelivr.net',
    ];

    private function source(string $vue): string
    {
        $chemin = resource_path('views/' . $vue);
        $this->assertFileExists($chemin, "La vue $vue a disparu.");

        return file_get_contents($chemin);
    }

    public function test_aucune_page_publique_ne_charge_jsdelivr(): void
    {
        foreach (array_keys(self::PAGES) as $vue) {
            $source = $this->source($vue);

            foreach (self::HOTES_INTERDITS as $hote) {
                $this->assertStringNotContainsString(
                    $hote,
                    $source,
                    "$vue charge encore une ressource depuis $hote. Ce domaine est bloqué par le "
                        . "réseau de l'entreprise : la page s'affichera sans aucune mise en page. "
                        . "Rapatriez le fichier sous public/assets/vendor/."
                );
            }
        }
    }

    public function test_chaque_fichier_local_reference_existe_vraiment(): void
    {
        // Un chemin erroné ne lève aucune erreur : le navigateur reçoit un 404
        // et la page est aussi cassée qu'avant, sans que rien ne le signale
        // côté serveur. C'est le seul vrai risque de ce recâblage.
        foreach (array_keys(self::PAGES) as $vue) {
            $source = $this->source($vue);

            preg_match_all("/asset\('(assets\/vendor\/[^']+)'\)/", $source, $trouves);

            $this->assertNotEmpty(
                $trouves[1],
                "$vue ne référence aucun fichier local : le recâblage a-t-il été défait ?"
            );

            foreach (array_unique($trouves[1]) as $chemin) {
                $this->assertFileExists(
                    public_path($chemin),
                    "$vue référence $chemin, qui n'existe pas sous public/."
                );
            }
        }
    }

    public function test_chaque_page_reference_les_bibliotheques_dont_elle_a_besoin(): void
    {
        // Le pendant du test précédent : lui vérifie qu'aucune référence ne
        // pointe dans le vide, celui-ci qu'aucune bibliothèque n'a été perdue
        // en route. Sans lui, supprimer purement et simplement la balise
        // Bootstrap passerait les deux autres tests — et la page serait aussi
        // cassée qu'au départ.
        foreach (self::PAGES as $vue => $attendus) {
            $source = $this->source($vue);

            foreach ($attendus as $chemin) {
                $this->assertFileExists(
                    public_path($chemin),
                    "Le fichier $chemin manque sous public/ : $vue en a besoin."
                );

                $this->assertStringContainsString(
                    $chemin,
                    $source,
                    "$vue ne référence plus $chemin."
                );
            }
        }
    }
}
