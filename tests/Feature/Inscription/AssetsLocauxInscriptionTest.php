<?php

namespace Tests\Feature\Inscription;

use Tests\TestCase;

/**
 * ============================================================================
 *  LE FORMULAIRE PUBLIC D'INSCRIPTION NE DÉPEND PLUS DE jsdelivr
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
 * cosmétique. Et `/inscription` est une page PUBLIQUE, remplie par des
 * coopératives depuis des connexions quelconques — n'importe quel réseau
 * restrictif la rendait inutilisable.
 *
 * Les fichiers sont donc désormais servis par l'application
 * (`public/assets/vendor/`, voir son README pour la provenance et les
 * empreintes).
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN TEST, ET PAS SEULEMENT UN COMMENTAIRE
 * ----------------------------------------------------------------------------
 *
 * Parce que la régression est invisible pour celui qui l'introduit. Copier une
 * balise `<script>` depuis la documentation d'une bibliothèque est le geste le
 * plus naturel du monde, et sur le poste d'un développeur — souvent hors du
 * réseau filtré — la page continuera de s'afficher parfaitement. Le défaut
 * n'apparaîtra qu'en QA, ou chez une coopérative.
 *
 * ⚠️ CE TEST NE REND PAS LA PAGE : il lit le source des vues. Les rendre
 * demanderait une session, des campagnes ouvertes et un formulaire d'inscription
 * ouvert — trois conditions qui n'ont rien à voir avec ce qu'on vérifie ici, et
 * qui rendraient le test fragile pour de mauvaises raisons.
 */
class AssetsLocauxInscriptionTest extends TestCase
{
    /** Les deux vues du formulaire public d'inscription. */
    private const VUES = [
        'backend/auth/signup-step-1.blade.php',
        'backend/auth/signup-step-2.blade.php',
    ];

    /**
     * Les hôtes tiers interdits sur ces deux pages.
     *
     * ⚠️ `www.google.com` N'EST PAS DANS CETTE LISTE, et c'est délibéré :
     * reCAPTCHA ne peut pas être hébergé par nos soins. Si le filtrage réseau
     * s'étend un jour à Google, le formulaire cessera d'être soumettable et
     * aucun correctif de code n'y changera rien.
     *
     * `cdnjs.cloudflare.com`, `code.jquery.com` et `fonts.googleapis.com` n'y
     * sont pas non plus : ils passent aujourd'hui, et les rapatrier est un
     * chantier à part. Les ajouter ici le jour où ils seront traités.
     */
    private const HOTES_INTERDITS = [
        'cdn.jsdelivr.net',
    ];

    /** Les fichiers que ces vues doivent trouver sous public/. */
    private const ASSETS_ATTENDUS = [
        'assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css',
        'assets/vendor/select2-4.1.0-rc.0/css/select2.min.css',
        'assets/vendor/select2-4.1.0-rc.0/js/select2.min.js',
        'assets/vendor/sweetalert2-11.7.3/sweetalert2.min.css',
        'assets/vendor/sweetalert2-11.7.3/sweetalert2.all.min.js',
    ];

    private function source(string $vue): string
    {
        $chemin = resource_path('views/' . $vue);
        $this->assertFileExists($chemin, "La vue $vue a disparu.");

        return file_get_contents($chemin);
    }

    public function test_les_vues_d_inscription_ne_chargent_plus_jsdelivr(): void
    {
        foreach (self::VUES as $vue) {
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
        foreach (self::VUES as $vue) {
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

    public function test_les_cinq_bibliotheques_sont_bien_presentes(): void
    {
        // Le pendant du test précédent : lui vérifie qu'aucune référence ne
        // pointe dans le vide, celui-ci qu'aucune bibliothèque n'a été oubliée
        // en route. Sans lui, supprimer purement et simplement la balise
        // Bootstrap passerait les deux autres tests.
        foreach (self::ASSETS_ATTENDUS as $chemin) {
            $this->assertFileExists(
                public_path($chemin),
                "Le fichier $chemin manque sous public/ : la page d'inscription en a besoin."
            );
        }

        foreach (self::VUES as $vue) {
            $source = $this->source($vue);

            foreach (self::ASSETS_ATTENDUS as $chemin) {
                $this->assertStringContainsString(
                    $chemin,
                    $source,
                    "$vue ne référence plus $chemin."
                );
            }
        }
    }
}
