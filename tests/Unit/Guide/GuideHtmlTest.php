<?php

namespace Tests\Unit\Guide;

use App\Support\GuideHtml;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE NETTOYAGE DU HTML DES RÉPONSES DU GUIDE
 * ============================================================================
 *
 * Depuis que les réponses se saisissent dans un éditeur de texte enrichi, le
 * volet d'aide les affiche SANS les échapper — c'est la seule façon d'obtenir du
 * gras, des listes et des liens à l'écran.
 *
 * ⚠️ CE QUE CES TESTS PROTÈGENT : une attaque dite « XSS stockée ». Si du
 * JavaScript parvient à être enregistré dans une réponse, il s'exécute ensuite
 * chez CHAQUE utilisateur qui ouvre le guide, avec sa session et ses droits. Une
 * seule ligne enregistrée une fois suffit.
 *
 * GuideHtml applique une LISTE BLANCHE : on énumère ce qui est autorisé, tout le
 * reste tombe. Ces tests vérifient les deux côtés de la promesse — le dangereux
 * disparaît, le légitime survit.
 */
class GuideHtmlTest extends TestCase
{
    // ------------------------------------------------------------------------
    //  CE QUI DOIT SURVIVRE
    // ------------------------------------------------------------------------

    /** La mise en forme courante traverse le nettoyage sans dommage. */
    public function test_la_mise_en_forme_legitime_est_conservee(): void
    {
        $html = '<p>Bonjour <strong>Marie</strong>, voici <em>la marche à suivre</em> :</p>'
            . '<ul><li>Ouvrir l\'application</li><li>Choisir « Achat »</li></ul>';

        $this->assertSame($html, GuideHtml::clean($html));
    }

    /** Les titres, citations et listes numérotées sont autorisés. */
    public function test_les_titres_et_listes_numerotees_sont_conserves(): void
    {
        $html = '<h2>Étape 1</h2><ol><li>Premier</li></ol><blockquote>À noter</blockquote>';

        $this->assertSame($html, GuideHtml::clean($html));
    }

    /**
     * Les listes imbriquées survivent aussi.
     *
     * C'est le format que produit Trix quand on utilise le bouton « décaler vers
     * la droite » : la sous-liste est placée DANS le <li> parent.
     */
    public function test_une_liste_imbriquee_est_conservee(): void
    {
        $html = '<ul><li>Premier<ul><li>Sous-point</li></ul></li><li>Second</li></ul>';

        $this->assertSame($html, GuideHtml::clean($html));
    }

    /** Les accents ne doivent pas ressortir abîmés (piège classique de l'UTF-8). */
    public function test_les_accents_sont_preserves(): void
    {
        $html = '<p>Coopérative à Abengourou — déjà réglé</p>';

        $this->assertSame($html, GuideHtml::clean($html));
    }

    // ------------------------------------------------------------------------
    //  CE QUI DOIT TOMBER
    // ------------------------------------------------------------------------

    /** Une balise script part AVEC son contenu : le code ne doit pas s'afficher. */
    public function test_une_balise_script_disparait_avec_son_contenu(): void
    {
        $clean = GuideHtml::clean('<p>Avant</p><script>alert(1)</script><p>Après</p>');

        $this->assertSame('<p>Avant</p><p>Après</p>', $clean);
        $this->assertStringNotContainsString('alert', $clean);
    }

    /**
     * ⚠️ Le piège le plus courant : pas besoin de balise <script> pour exécuter du
     * JavaScript. Un attribut « onclick », « onerror » ou « onmouseover » suffit.
     * C'est ce que rate un nettoyage qui ne filtrerait que les balises.
     */
    public function test_les_attributs_evenements_sont_retires(): void
    {
        $this->assertSame('<p>Cliquez</p>', GuideHtml::clean('<p onclick="alert(1)">Cliquez</p>'));
        $this->assertSame('', GuideHtml::clean('<img src=x onerror="alert(1)">'));
        $this->assertStringNotContainsString('onmouseover', GuideHtml::clean('<p onmouseover="alert(1)">Texte</p>'));
    }

    /** Une balise style part aussi avec son contenu : sinon la CSS s'afficherait. */
    public function test_une_balise_style_disparait_avec_son_contenu(): void
    {
        $this->assertSame('<p>Texte</p>', GuideHtml::clean('<style>body{display:none}</style><p>Texte</p>'));
    }

    /** Les cadres externes ne sont pas autorisés. */
    public function test_un_iframe_est_retire(): void
    {
        $this->assertSame('<p>Texte</p>', GuideHtml::clean('<iframe src="https://exemple.test"></iframe><p>Texte</p>'));
    }

    // ------------------------------------------------------------------------
    //  LES LIENS
    // ------------------------------------------------------------------------

    /**
     * ⚠️ « javascript: » dans un href exécute du code au clic, sans aucune balise
     * suspecte. Le lien perd son adresse mais garde son texte : l'information
     * reste lisible, elle n'est simplement plus cliquable.
     */
    public function test_un_lien_javascript_est_neutralise(): void
    {
        $clean = GuideHtml::clean('<a href="javascript:alert(1)">Piège</a>');

        $this->assertStringNotContainsString('javascript', $clean);
        $this->assertStringContainsString('Piège', $clean);
    }

    /** Un lien http reçoit les protections d'ouverture en nouvel onglet. */
    public function test_un_lien_externe_est_protege(): void
    {
        $clean = GuideHtml::clean('<a href="https://setbc.ci/aide">Aide</a>');

        $this->assertStringContainsString('href="https://setbc.ci/aide"', $clean);
        // Sans rel="noopener", la page ouverte peut manipuler celle d'origine.
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
    }

    /** Un lien interne reste tel quel, sans ouverture en nouvel onglet. */
    public function test_un_lien_interne_reste_dans_l_application(): void
    {
        $clean = GuideHtml::clean('<a href="/rechargements/pos">Rechargements</a>');

        $this->assertStringContainsString('href="/rechargements/pos"', $clean);
        $this->assertStringNotContainsString('target=', $clean);
    }

    // ------------------------------------------------------------------------
    //  LE DÉBALLAGE
    // ------------------------------------------------------------------------

    /**
     * Une balise inconnue est retirée mais son texte reste : on perd la mise en
     * forme, jamais l'information.
     */
    public function test_une_balise_inconnue_est_deballee_sans_perdre_le_texte(): void
    {
        $this->assertSame('<p>Du rouge ici</p>', GuideHtml::clean('<p>Du <span style="color:red">rouge</span> ici</p>'));
    }

    /** Du HTML mal fermé ne fait pas échouer le nettoyage. */
    public function test_un_html_mal_ferme_ne_casse_pas(): void
    {
        $clean = GuideHtml::clean('<p>Bonjour <strong>Marie');

        $this->assertStringContainsString('Marie', $clean);
        $this->assertStringNotContainsString('<script', $clean);
    }

    /** Une valeur vide ou nulle ne déclenche pas d'erreur. */
    public function test_une_valeur_vide_rend_une_chaine_vide(): void
    {
        $this->assertSame('', GuideHtml::clean(''));
        $this->assertSame('', GuideHtml::clean(null));
        $this->assertSame('', GuideHtml::clean('   '));
    }

    // ------------------------------------------------------------------------
    //  « EST-CE VIDE ? »
    // ------------------------------------------------------------------------

    /**
     * L'éditeur produit « <p><br></p> » pour une zone vide : ça passe pour rempli
     * alors que rien ne s'affichera. isBlank sert précisément à refuser ça.
     */
    public function test_un_paragraphe_vide_compte_comme_vide(): void
    {
        $this->assertTrue(GuideHtml::isBlank('<p><br></p>'));
        // L'espace insécable n'est pas vu comme un blanc par trim() : les éditeurs
        // en sèment, et une réponse qui n'en contient que ça est vide.
        $this->assertTrue(GuideHtml::isBlank('<p>&nbsp;</p>'));
        $this->assertTrue(GuideHtml::isBlank(''));
    }

    /** Une réponse qui porte du texte n'est pas vide. */
    public function test_une_reponse_avec_du_texte_n_est_pas_vide(): void
    {
        $this->assertFalse(GuideHtml::isBlank('<p>Texte</p>'));
    }

    // ------------------------------------------------------------------------
    //  LES ANCIENNES RÉPONSES (texte brut)
    // ------------------------------------------------------------------------

    /**
     * Les réponses saisies avant l'éditeur sont du texte avec de vrais retours à
     * la ligne. Une ligne vide sépare deux paragraphes, un simple retour devient
     * un <br>. Sans ça, elles s'écraseraient toutes sur une seule ligne.
     */
    public function test_le_texte_brut_devient_des_paragraphes(): void
    {
        $html = GuideHtml::fromPlainText("Première ligne\nDeuxième ligne\n\nAutre paragraphe");

        $this->assertSame('<p>Première ligne<br>Deuxième ligne</p><p>Autre paragraphe</p>', $html);
    }

    /** Un texte brut contenant des chevrons est échappé, pas interprété. */
    public function test_le_texte_brut_est_echappe(): void
    {
        $html = GuideHtml::fromPlainText('Attention <script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /** On sait reconnaître une ancienne réponse d'une nouvelle. */
    public function test_on_distingue_le_texte_brut_du_html(): void
    {
        $this->assertTrue(GuideHtml::looksLikePlainText("Bonjour\nMarie"));
        $this->assertFalse(GuideHtml::looksLikePlainText('<p>Bonjour</p>'));
        $this->assertFalse(GuideHtml::looksLikePlainText(''));
    }
}
