<?php

namespace Tests\Unit\Utilities;

use Carbon\Carbon;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * ============================================================================
 *  UN HORODATAGE SUR DEUX LIGNES
 * ============================================================================
 *
 * format_date_two_lines() rend la date sur une ligne et l'heure en dessous :
 *
 *     12-08-2026
 *     14:32:07
 *
 * C'est la mise en forme partagée par toute l'application. Un test ici protège
 * donc TOUS les écrans qui affichent une date avec son heure — d'où le soin
 * porté aux cas limites : une valeur absente ou abîmée ne doit jamais produire
 * une date d'apparence plausible.
 */
class FormatDateTwoLinesTest extends TestCase
{
    /** Le cas courant : deux blocs, la date puis l'heure. */
    public function test_la_date_et_l_heure_sont_sur_deux_lignes_distinctes(): void
    {
        $rendu = (string) format_date_two_lines('2026-08-12 14:32:07');

        $this->assertStringContainsString('<div class="whitespace-nowrap">12-08-2026</div>', $rendu);
        $this->assertStringContainsString('14:32:07</div>', $rendu);

        // Deux <div> = deux lignes. Un seul voudrait dire que tout est collé.
        $this->assertSame(2, substr_count($rendu, '<div'));
    }

    /**
     * Un objet Carbon est accepté au même titre qu'une chaîne.
     *
     * C'est la forme que renvoient la plupart des colonnes Eloquent : sans cela,
     * le helper marcherait dans les tableaux bruts et échouerait dans les vues.
     */
    public function test_un_objet_carbon_est_accepte(): void
    {
        $rendu = (string) format_date_two_lines(Carbon::parse('2026-08-12 14:32:07'));

        $this->assertStringContainsString('12-08-2026', $rendu);
        $this->assertStringContainsString('14:32:07', $rendu);
    }

    /** Les formats sont réglables, pour les écrans qui n'affichent pas les secondes. */
    public function test_les_formats_peuvent_etre_choisis(): void
    {
        $rendu = (string) format_date_two_lines('2026-08-12 14:32:07', 'd/m/Y', 'H:i');

        $this->assertStringContainsString('12/08/2026', $rendu);
        $this->assertStringContainsString('14:32', $rendu);
        $this->assertStringNotContainsString('14:32:07', $rendu);
    }

    /**
     * La couleur de l'heure est réglable, et ne déborde pas sur la date.
     *
     * Sur l'écran des paiements en échec, une date de plus de six mois s'affiche
     * en blanc sur un pavé ROUGE. Le gris par défaut y serait presque illisible
     * — justement sur les lignes qu'on veut faire remarquer.
     */
    public function test_la_couleur_de_l_heure_est_reglable(): void
    {
        $rendu = (string) format_date_two_lines('2026-08-12 14:32:07', 'd-m-Y', 'H:i:s', 'text-gray-100');

        $this->assertStringContainsString('text-gray-100', $rendu);
        $this->assertStringNotContainsString('text-gray-500', $rendu);

        // La classe ne doit toucher QUE la 2e ligne : la date garde son style.
        $ligneDeLaDate = substr($rendu, 0, strpos($rendu, '</div>'));
        $this->assertStringNotContainsString('text-gray-100', $ligneDeLaDate);
    }

    /**
     * ⚠️ LE CAS QUI COMPTE LE PLUS : une valeur absente rend une case VIDE.
     *
     * strtotime(null) et strtotime('') valent 0 en PHP, soit le 1er janvier 1970.
     * Sans ce garde-fou, une colonne « Date de traitement » jamais renseignée
     * afficherait « 01-01-1970 » — une date d'apparence normale, qu'un lecteur
     * prendrait pour un fait au lieu d'y voir une donnée manquante.
     */
    public function test_une_valeur_absente_rend_une_case_vide(): void
    {
        $this->assertSame('', (string) format_date_two_lines(null));
        $this->assertSame('', (string) format_date_two_lines(''));
        $this->assertSame('', (string) format_date_two_lines('0000-00-00 00:00:00'));
    }

    /** Une valeur illisible rend une case vide, pas une date inventée. */
    public function test_une_valeur_illisible_rend_une_case_vide(): void
    {
        $this->assertSame('', (string) format_date_two_lines('pas une date'));
    }

    /**
     * Le rendu est un HtmlString, donc Blade l'écrit tel quel avec {{ }}.
     *
     * C'est ce qui évite d'écrire {!! !!} au point d'appel. Si ce test tombe,
     * tous les écrans afficheront « &lt;div&gt; » en toutes lettres.
     */
    public function test_le_rendu_traverse_blade_sans_etre_echappe(): void
    {
        $rendu = format_date_two_lines('2026-08-12 14:32:07');

        $this->assertInstanceOf(HtmlString::class, $rendu);
        // e() est exactement ce que Blade appelle derrière {{ }}.
        $this->assertStringContainsString('<div', e($rendu));
    }

    /**
     * Le CONTENU reste échappé : aucun « < » étranger n'atteint la page.
     *
     * Le helper laisse passer sa PROPRE structure sans échappement ; il ne doit
     * pas pour autant laisser passer n'importe quoi.
     *
     * À noter, parce que c'est contre-intuitif : date() mange le format avant
     * nous. « s », « c », « r », « i », « p » et « t » sont tous des codes de
     * format, donc « <script> » ressort déjà en bouillie de chiffres. On ne peut
     * donc pas vérifier qu'on retrouve « &lt;script&gt; » à l'identique — on
     * vérifie ce qui compte vraiment : que les seuls chevrons de la sortie sont
     * les nôtres, et que ceux venus du format ont bien été neutralisés.
     */
    public function test_le_contenu_du_format_est_echappe(): void
    {
        $rendu = (string) format_date_two_lines('2026-08-12 14:32:07', '<script>x</script>', 'H:i');

        $this->assertStringNotContainsString('<script', $rendu);

        // La preuve que e() est bien passé : les chevrons du format sont devenus
        // du texte inoffensif.
        $this->assertStringContainsString('&lt;', $rendu);

        // 4 chevrons ouvrants = <div> et </div>, deux fois. Pas un de plus.
        $this->assertSame(4, substr_count($rendu, '<'));
    }
}
