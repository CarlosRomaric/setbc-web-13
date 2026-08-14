<?php

namespace Tests\Unit\Support;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\User;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES NUMÉROS FABRIQUÉS PAR LES TESTS DOIVENT POUVOIR EXISTER POUR DE VRAI
 * ============================================================================
 *
 * ⚠️ CE FICHIER TESTE LES FACTORIES ELLES-MÊMES, ce qui n'est pas courant. Il le
 * fait parce que la FIDÉLITÉ des données de test est ici une propriété du système,
 * pas un détail de confort.
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QU'IL EMPÊCHE DE REVENIR
 * ----------------------------------------------------------------------------
 *
 * Les factories tiraient « numerify('##########') » : DIX CHIFFRES QUELCONQUES.
 * Elles fabriquaient donc des numéros impossibles en production — commençant par
 * 2, par 9, par 3.
 *
 * Une fois sur mille environ, le tirage commençait par « 225 ». La normalisation
 * des requêtes Mobile Money retire l'indicatif ivoirien « 225 » en tête : le
 * numéro tombait à sept chiffres, « digits:10 » le refusait, et
 * MobileMoneyOtpVerifyTest échouait — **au hasard**, sans que personne n'ait rien
 * changé. Un test qui échoue au hasard est pire qu'un test manquant : il apprend
 * à l'équipe à ignorer le rouge.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE MÉTIER, VENUE DU TERRAIN
 * ----------------------------------------------------------------------------
 *
 * En production comme en qualification, « farmers.phone » fait DIX chiffres, et
 * un mobile ivoirien commence par 01 (Moov), 05 (MTN) ou 07 (Orange) — les trois
 * préfixes que l'application reconnaît elle-même (Purchase::mobileMoneyOperator).
 *
 * ⚠️ « 22 » N'EST PAS UN PRÉFIXE ATTRIBUÉ. C'est ce qui rend la normalisation sûre
 * en production ; c'est aussi pourquoi il ne faut pas le réintroduire ici.
 *
 * ⚠️ La base LOCALE, elle, contient des numéros factices et hors format (environ
 * 11 000 producteurs sur 248 000 n'ont pas dix chiffres). Ne jamais s'en servir
 * pour conclure sur la production.
 */
class NumerosDeTestRealistesTest extends TestCase
{
    /** Les trois préfixes mobiles attribués en Côte d'Ivoire. */
    private const PREFIXES_ATTENDUS = ['01', '05', '07'];

    /**
     * Le nombre de tirages examinés.
     *
     * Assez pour que les trois préfixes sortent, et pour qu'un retour à
     * « dix chiffres quelconques » soit détecté immédiatement : avec un tirage
     * libre, la probabilité que 60 numéros commencent tous par 01, 05 ou 07 est
     * de 0,3^60, autrement dit nulle.
     */
    private const TIRAGES = 60;

    /**
     * ⚠️ On n'écrit RIEN en base : « make() » et non « create() ».
     *
     * C'est ce qui permet à ce test de vivre dans la suite unitaire, sans
     * transaction ni nettoyage — et de rester instantané malgré 240 tirages.
     */
    private function numeros(string $modele, string $champ = 'phone'): array
    {
        $numeros = [];

        for ($i = 0; $i < self::TIRAGES; $i++) {
            $numeros[] = (string) $modele::factory()->make()->{$champ};
        }

        return $numeros;
    }

    /**
     * ⚠️ LE TEST CENTRAL : dix chiffres, et un préfixe qui existe.
     *
     * Les quatre factories sont vérifiées ensemble, exprès. Elles partagent le
     * même trait ; les traiter séparément laisserait croire qu'on peut en corriger
     * une sans les autres.
     */
    public function test_les_factories_produisent_des_numeros_ivoiriens_plausibles(): void
    {
        $sources = [
            'Farmer' => $this->numeros(Farmer::class),
            'User' => $this->numeros(User::class),
            'Agribusiness' => $this->numeros(Agribusiness::class),
            'Delegation' => $this->numeros(Delegation::class, 'manager_phone'),
        ];

        foreach ($sources as $nom => $numeros) {
            foreach ($numeros as $numero) {
                $this->assertMatchesRegularExpression(
                    '/^(01|05|07)\d{8}$/',
                    $numero,
                    "{$nom}Factory a produit « {$numero} », qui ne peut pas exister en Côte d'Ivoire."
                );
            }
        }
    }

    /**
     * Le cas exact qui rendait un test instable : aucun numéro en « 225 ».
     *
     * ⚠️ CE TEST EST DOCUMENTAIRE, PAS PROTECTEUR — et il faut le savoir. Un « 225 »
     * ne sort qu'une fois sur mille : sur 180 tirages, il passerait au vert environ
     * huit fois sur dix MÊME avec l'ancien générateur. Vérifié en remettant le
     * tirage libre : celui-ci l'a laissé passer.
     *
     * Ce qui protège réellement, c'est le test précédent — la liste blanche de
     * préfixes, qui échoue au premier numéro impossible. Celui-ci nomme le défaut
     * pour qui lira le fichier dans six mois ; il ne le garde pas.
     */
    public function test_aucun_numero_ne_commence_par_l_indicatif_225(): void
    {
        foreach ([Farmer::class, User::class, Agribusiness::class] as $modele) {
            foreach ($this->numeros($modele) as $numero) {
                $this->assertStringStartsNotWith(
                    '225',
                    $numero,
                    "Un numéro commençant par « 225 » sera amputé par la normalisation Mobile Money."
                );
            }
        }
    }

    /**
     * Les trois opérateurs sortent tous : le tirage n'est pas figé sur un seul.
     *
     * Sans cette garde, remplacer le tirage par une constante — « 07… » pour tout
     * le monde — passerait inaperçu, et les tests ne verraient jamais les cas Moov
     * ni MTN.
     */
    public function test_les_trois_operateurs_sont_representes(): void
    {
        $prefixes = array_map(
            fn (string $numero) => substr($numero, 0, 2),
            $this->numeros(Farmer::class)
        );

        foreach (self::PREFIXES_ATTENDUS as $attendu) {
            $this->assertContains(
                $attendu,
                $prefixes,
                "Le préfixe {$attendu} n'est jamais tiré : le hasard a disparu du générateur."
            );
        }
    }
}
