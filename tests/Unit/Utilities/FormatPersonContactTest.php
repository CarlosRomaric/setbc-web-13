<?php

namespace Tests\Unit\Utilities;

use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * ============================================================================
 *  UNE PERSONNE ET SON CONTACT, SUR DEUX LIGNES
 * ============================================================================
 *
 * format_person_contact() alimente les colonnes « Producteur/Contact » et
 * « Délégué/Contact ». Elle remplace un découpage de numéro recopié à la main
 * dans quatre colonnes de PaiementFailedTable.
 *
 * Le test le plus utile ici n'est pas celui du cas courant : c'est celui du
 * numéro ABÎMÉ. L'ancien code groupait n'importe quelle longueur par paires, si
 * bien qu'un numéro incomplet ressortait avec l'apparence d'un numéro valide.
 */
class FormatPersonContactTest extends TestCase
{
    /** Une personne quelconque, sans passer par la base. */
    private function personne(?string $nom = 'KOUAME', ?string $prenom = 'Yao', ?string $telephone = '0576919999')
    {
        return (object) ['lastname' => $nom, 'firstname' => $prenom, 'phone' => $telephone];
    }

    /** Le cas courant : le nom au-dessus, le numéro en dessous. */
    public function test_le_nom_est_au_dessus_du_numero(): void
    {
        $rendu = (string) format_person_contact($this->personne());

        $this->assertStringContainsString('KOUAME Yao', $rendu);
        $this->assertStringContainsString('05 76 91 99 99', $rendu);

        // L'ordre compte : le nom doit apparaître AVANT le numéro.
        $this->assertLessThan(
            strpos($rendu, '05 76 91 99 99'),
            strpos($rendu, 'KOUAME Yao'),
            'Le numéro est affiché avant le nom.'
        );
    }

    /** L'indicatif pays est écarté, comme le faisait l'ancien code à la main. */
    public function test_l_indicatif_pays_est_ecarte(): void
    {
        $rendu = (string) format_person_contact($this->personne('DIALLO', 'Awa', '2250576919999'));

        $this->assertStringContainsString('05 76 91 99 99', $rendu);
    }

    /**
     * ⚠️ LE CAS QUI COMPTE : un numéro qui ne fait pas dix chiffres n'est PAS groupé.
     *
     * L'ancien code découpait par paires quelle que soit la longueur : « 0576919 »
     * ressortait « 05 76 91 9 », c'est-à-dire avec l'apparence d'un numéro valide.
     * Une donnée douteuse doit rester visiblement douteuse.
     */
    public function test_un_numero_incomplet_n_est_pas_groupe(): void
    {
        $rendu = (string) format_person_contact($this->personne('BAMBA', 'Ali', '0576919'));

        $this->assertStringContainsString('0576919', $rendu);
        $this->assertStringNotContainsString('05 76 91', $rendu);
    }

    /**
     * La couleur ne s'applique qu'au NUMÉRO, jamais au nom.
     *
     * Sur l'écran des paiements en échec, le numéro du délégué est en rouge.
     * Avant, la couleur était posée sur la colonne entière : le nom aurait donc
     * viré au rouge lui aussi, et aurait eu l'air d'accuser le délégué.
     */
    public function test_la_couleur_ne_touche_que_le_numero(): void
    {
        $rendu = (string) format_person_contact($this->personne(), 'text-red-500');

        $this->assertSame(1, substr_count($rendu, 'text-red-500'));

        $ligneDuNom = substr($rendu, 0, strpos($rendu, '</div>'));
        $this->assertStringNotContainsString('text-red-500', $ligneDuNom);
    }

    /** Une personne absente rend un tiret, et surtout ne fait pas tomber la page. */
    public function test_une_personne_absente_rend_un_tiret(): void
    {
        $rendu = (string) format_person_contact(null);

        $this->assertStringContainsString('&mdash;', $rendu);
    }

    /** Sans numéro, seule la ligne du nom est produite. */
    public function test_sans_numero_seul_le_nom_est_affiche(): void
    {
        $rendu = (string) format_person_contact($this->personne('KONE', 'Sita', null));

        $this->assertStringContainsString('KONE Sita', $rendu);
        $this->assertSame(1, substr_count($rendu, '<div'));
    }

    /**
     * ⚠️ LE NOM EST ÉCHAPPÉ.
     *
     * Le nom vient de la BASE, donc d'une saisie humaine. La fonction rend du
     * HTML non échappé par la vue : c'est ici, et nulle part ailleurs, que
     * l'échappement doit avoir lieu.
     */
    public function test_le_nom_est_echappe(): void
    {
        $rendu = (string) format_person_contact($this->personne('<script>alert(1)</script>', '', null));

        $this->assertStringNotContainsString('<script>', $rendu);
        $this->assertStringContainsString('&lt;script&gt;', $rendu);
    }

    /** Le rendu traverse Blade sans être échappé une seconde fois. */
    public function test_le_rendu_traverse_blade(): void
    {
        $rendu = format_person_contact($this->personne());

        $this->assertInstanceOf(HtmlString::class, $rendu);
        $this->assertStringContainsString('<div', e($rendu));
    }
}
