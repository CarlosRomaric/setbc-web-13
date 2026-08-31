<?php

namespace Tests\Unit\Ccc;

use App\Services\Ccc\CccContactNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Les téléphones et emails du Conseil sont du texte libre saisi sur des années.
 *
 * Ces tests figent la règle la plus importante de tout l'import : un numéro
 * qu'on ne sait pas lire est REFUSÉ, jamais réparé. Le numéro du gérant devient
 * l'identifiant de connexion et le destinataire du SMS d'activation ; deviner un
 * chiffre, c'est ouvrir un compte sur le téléphone de quelqu'un d'autre.
 */
class CccContactNormalizerTest extends TestCase
{
    /** @var CccContactNormalizer */
    private $normalizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->normalizer = new CccContactNormalizer();
    }

    /**
     * @dataProvider numerosAcceptes
     */
    public function test_les_ecritures_courantes_sont_ramenees_a_dix_chiffres(string $brut, string $attendu): void
    {
        $this->assertSame($attendu, $this->normalizer->premierMobile($brut), "Entrée : « {$brut} »");
    }

    public function numerosAcceptes(): array
    {
        return [
            'déjà propre' => ['0707070707', '0707070707'],
            'avec espaces' => ['07 07 07 07 07', '0707070707'],
            'avec tirets' => ['07-07-07-07-07', '0707070707'],
            'avec points' => ['07.07.07.07.07', '0707070707'],
            'indicatif +225' => ['+225 07 07 07 07 07', '0707070707'],
            'indicatif 225 collé' => ['2250707070707', '0707070707'],
            'indicatif 00225' => ['0022507 07 07 07 07', '0707070707'],
            'préfixe 01' => ['0107070707', '0107070707'],
            'préfixe 05' => ['0507070707', '0507070707'],
            'espaces autour' => ['  0707070707  ', '0707070707'],
        ];
    }

    /**
     * @dataProvider numerosRefuses
     */
    public function test_ce_qui_n_est_pas_lisible_est_refuse(string $brut): void
    {
        $this->assertNull($this->normalizer->premierMobile($brut), "Entrée : « {$brut} »");
    }

    public function numerosRefuses(): array
    {
        return [
            // Ancien format, avant la renumérotation. Le « réparer » en devinant
            // un préfixe créerait un compte sur le téléphone d'un inconnu.
            'huit chiffres hérités' => ['07070707'],
            'préfixe inexistant' => ['0607070707'],
            'préfixe fixe' => ['2707070707'],
            'trop long' => ['070707070707'],
            'vide' => [''],
            'que des espaces' => ['   '],
            'pas de chiffres' => ['néant'],
            'neuf chiffres' => ['070707070'],
        ];
    }

    public function test_un_contact_multiple_rend_tous_les_numeros_dans_l_ordre(): void
    {
        $this->assertSame(
            ['0707070707', '0505050505'],
            $this->normalizer->mobiles('07 07 07 07 07 / 05 05 05 05 05')
        );
    }

    public function test_un_contact_multiple_ecarte_les_numeros_illisibles(): void
    {
        // Le premier est un ancien numéro à huit chiffres : on ne garde que le second.
        $this->assertSame(
            ['0505050505'],
            $this->normalizer->mobiles('07070707 , 0505050505')
        );
    }

    public function test_les_doublons_sont_ecartes(): void
    {
        $this->assertSame(
            ['0707070707'],
            $this->normalizer->mobiles('0707070707 / 07 07 07 07 07')
        );
    }

    public function test_un_contact_sans_aucun_numero_lisible_rend_une_liste_vide(): void
    {
        $this->assertSame([], $this->normalizer->mobiles('néant'));
    }

    public function test_un_email_est_mis_en_minuscules_et_deborde(): void
    {
        $this->assertSame('gerant@example.com', $this->normalizer->email('  Gerant@Example.COM  '));
    }

    public function test_un_email_invalide_est_refuse(): void
    {
        $this->assertNull($this->normalizer->email('pas-une-adresse'));
        $this->assertNull($this->normalizer->email(''));
        $this->assertNull($this->normalizer->email(null));
    }

    /**
     * L'adresse fabriquée doit être STABLE : rejouer l'import ne doit pas en
     * produire une seconde, sans quoi le contrôle d'unicité du formulaire
     * refuserait la demande au deuxième passage.
     */
    public function test_l_adresse_fabriquee_est_deterministe_et_distincte_par_role(): void
    {
        $pca = $this->normalizer->emailFabrique('pca', 'SC070965', 'cooperatives.setbc.invalid');
        $gerant = $this->normalizer->emailFabrique('gerant', 'SC070965', 'cooperatives.setbc.invalid');

        $this->assertSame('pca.sc070965@cooperatives.setbc.invalid', $pca);
        $this->assertNotSame($pca, $gerant, "Le formulaire exige que les deux emails diffèrent.");
        $this->assertSame($pca, $this->normalizer->emailFabrique('pca', 'SC070965', 'cooperatives.setbc.invalid'));
    }
}
