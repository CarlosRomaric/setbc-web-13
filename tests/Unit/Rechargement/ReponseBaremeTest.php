<?php

namespace Tests\Unit\Rechargement;

use App\Services\Rechargement\ReponseBareme;
use Tests\TestCase;

/**
 * ============================================================================
 *  UNE DEMANDE VA-T-ELLE ARRIVER CHEZ PANELYS ? LA RÉPONSE TIENT DANS « object »
 * ============================================================================
 *
 * Ce test fige le prédicat qui décide du sort d'une demande de rechargement.
 * Les trois formes de réponse ci-dessous ont été relevées en PRODUCTION, et
 * elles sont reproduites telles quelles : une forme inventée « qui suffit à
 * faire passer le test » finirait par diverger de la vraie et rendrait ce
 * fichier rassurant à tort.
 *
 * ⚠️ LE PIÈGE CENTRAL : « status » VAUT TOUJOURS false.
 * Y compris quand la demande aboutit. Ce champ ne distingue donc RIEN, et tout
 * code qui le lirait comme un drapeau de succès se tromperait dans 100 % des
 * cas. C'est « object » qui porte l'information.
 */
class ReponseBaremeTest extends TestCase
{
    /**
     * Le cas qui MARCHE : un code de barème réel, des frais à zéro.
     *
     * ⚠️ ZÉRO N'EST PAS UNE ABSENCE. Aucun frais n'est applicable au
     * rechargement par banque : zéro est le barème NOMINAL. Un prédicat écrit
     * avec « if ($fees) » rejetterait donc exactement le cas qui fonctionne —
     * c'est l'erreur que ce test rend impossible.
     */
    public function test_un_code_reel_avec_des_frais_a_zero_est_exploitable(): void
    {
        $bareme = ReponseBareme::depuis($this->reponse([
            'error' => false,
            'errorMessage' => null,
            'feesCode' => '4729161586',
            'fees' => 0,
        ]));

        $this->assertTrue($bareme->estExploitable());
        $this->assertSame('4729161586', $bareme->feesCode());
        $this->assertSame(0, $bareme->frais());
    }

    /** Un barème réel non nul est honoré tel quel. */
    public function test_un_bareme_non_nul_est_honore(): void
    {
        $bareme = ReponseBareme::depuis($this->reponse([
            'feesCode' => '1234567890',
            'fees' => 500,
        ]));

        $this->assertTrue($bareme->estExploitable());
        $this->assertSame(500, $bareme->frais());
    }

    /**
     * Le cas qui NE MARCHE PAS, et qui ressemblait au précédent.
     *
     * ⚠️ « feesCode » ARRIVE ICI COMME LA CHAÎNE "null", PAS COMME LE null JSON.
     * Une chaîne de quatre caractères traverse is_null() ET empty() sans
     * encombre. C'est ce qui rendait ce cas indiscernable du cas qui marche :
     * les deux produisaient « 0 » à l'écran et la même ligne en base, mais l'un
     * arrivait chez Panelys et l'autre non.
     */
    public function test_la_chaine_null_nest_pas_un_code_de_bareme(): void
    {
        $bareme = ReponseBareme::depuis($this->reponse([
            'error' => false,
            'errorMessage' => null,
            'feesCode' => 'null',
            'fees' => null,
        ]));

        $this->assertFalse($bareme->estExploitable());
        $this->assertNull($bareme->feesCode());
        $this->assertSame(0, $bareme->frais());
    }

    /** La casse ne doit pas servir d'échappatoire : « NULL » n'est pas un code non plus. */
    public function test_la_chaine_null_est_ecartee_quelle_que_soit_la_casse(): void
    {
        $bareme = ReponseBareme::depuis($this->reponse([
            'feesCode' => 'NULL',
            'fees' => 0,
        ]));

        $this->assertFalse($bareme->estExploitable());
    }

    /** Un code présent mais des frais absents ne suffit pas : les deux sont nécessaires. */
    public function test_un_code_sans_frais_nest_pas_exploitable(): void
    {
        $bareme = ReponseBareme::depuis($this->reponse([
            'feesCode' => '4729161586',
            'fees' => null,
        ]));

        $this->assertFalse($bareme->estExploitable());
    }

    /** Des frais présents sans code non plus. */
    public function test_des_frais_sans_code_ne_sont_pas_exploitables(): void
    {
        $bareme = ReponseBareme::depuis($this->reponse([
            'feesCode' => null,
            'fees' => 0,
        ]));

        $this->assertFalse($bareme->estExploitable());
    }

    /** La première forme observée : « object » carrément nul. */
    public function test_un_object_nul_nest_pas_exploitable(): void
    {
        $bareme = ReponseBareme::depuis((object) [
            'status' => false,
            'code' => null,
            'response' => null,
            'object' => null,
        ]);

        $this->assertFalse($bareme->estExploitable());
        $this->assertNull($bareme->contenu());
    }

    /**
     * Passerelle injoignable : le client HTTP rend null.
     *
     * Un diagnostic ne doit JAMAIS ajouter une panne à la panne. Lire une
     * réponse absente doit rendre « non exploitable », pas lever une erreur.
     */
    public function test_une_reponse_absente_ne_leve_rien(): void
    {
        $this->assertFalse(ReponseBareme::depuis(null)->estExploitable());
        $this->assertFalse(ReponseBareme::depuis('')->estExploitable());
        $this->assertFalse(ReponseBareme::depuis(42)->estExploitable());
    }

    /** Un « object » vide n'invente pas de barème. */
    public function test_un_object_vide_nest_pas_exploitable(): void
    {
        $this->assertFalse(ReponseBareme::depuis($this->reponse([]))->estExploitable());
    }

    /**
     * Un code entouré d'espaces reste un code.
     *
     * On ne suppose rien de la propreté de ce que rend la passerelle : ce qui
     * compte est qu'un code réel ne soit pas perdu pour un espace de trop.
     */
    public function test_un_code_est_nettoye_de_ses_espaces(): void
    {
        $bareme = ReponseBareme::depuis($this->reponse([
            'feesCode' => '  4729161586 ',
            'fees' => 0,
        ]));

        $this->assertTrue($bareme->estExploitable());
        $this->assertSame('4729161586', $bareme->feesCode());
    }

    /**
     * La forme RÉELLE d'une réponse de la passerelle.
     *
     * « status » est à false dans TOUS les cas, y compris celui qui aboutit :
     * il est donc posé ici en dur, pour que personne ne soit tenté de s'en
     * servir en croyant qu'il varie.
     */
    private function reponse(array $object): object
    {
        return (object) [
            'status' => false,
            'code' => null,
            'response' => null,
            'object' => (object) $object,
        ];
    }
}
