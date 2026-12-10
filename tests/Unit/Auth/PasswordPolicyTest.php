<?php

namespace Tests\Unit\Auth;

use App\Services\Auth\PasswordPolicy;
use PHPUnit\Framework\TestCase;

/**
 * Unitaire PUR : ni base de données, ni requête HTTP, ni session.
 *
 * C'est tout l'intérêt d'avoir sorti cette règle du contrôleur : on peut couvrir
 * une douzaine de cas limites en quelques millisecondes. Les mêmes vérifications
 * faites à travers un formulaire web prendraient plusieurs secondes.
 */
class PasswordPolicyTest extends TestCase
{
    private function policy(): PasswordPolicy
    {
        return new PasswordPolicy();
    }

    /** @dataProvider motsDePasseValides */
    public function test_un_mot_de_passe_conforme_est_accepte(string $password): void
    {
        $this->assertTrue($this->policy()->isValid($password));
    }

    public function motsDePasseValides(): array
    {
        return [
            'minimum strict (8 caractères)' => ['Abcdefg1'],
            'plus long' => ['MonMotDePasse2026'],
            'avec caractères spéciaux' => ['Coop@2026!'],
            'chiffre en premier' => ['1Abcdefg'],
        ];
    }

    /** @dataProvider motsDePasseRefuses */
    public function test_un_mot_de_passe_non_conforme_est_refuse(string $raison, ?string $password): void
    {
        $this->assertFalse($this->policy()->isValid($password), $raison);
    }

    public function motsDePasseRefuses(): array
    {
        return [
            // [raison affichée si le test échoue, mot de passe testé]
            'null (champ non rempli)' => ['null accepté à tort', null],
            'chaîne vide' => ['chaîne vide acceptée à tort', ''],
            '7 caractères : un de trop peu' => ['7 caractères acceptés à tort', 'Abcdef1'],
            'sans majuscule' => ['absence de majuscule acceptée à tort', 'abcdefg1'],
            'sans minuscule' => ['absence de minuscule acceptée à tort', 'ABCDEFG1'],
            'sans chiffre' => ['absence de chiffre acceptée à tort', 'Abcdefgh'],
            'que des chiffres' => ['mot de passe purement numérique accepté à tort', '12345678'],
            // Pentest V3 : mots courants suivis de chiffres/symboles.
            'Azerty123' => ['mot courant accepté à tort', 'Azerty123'],
            'Password1' => ['mot courant accepté à tort', 'Password1'],
            'Setbc2026!' => ['nom de l\'application accepté à tort', 'Setbc2026!'],
            'MotDePasse2026' => ['mot courant accepté à tort', 'MotDePasse2026'],
            'P@ssw0rd1' => ['variante leet acceptée à tort', 'P@ssw0rd1'],
            '123Azerty' => ['mot courant précédé de chiffres accepté à tort', '123Azerty'],
        ];
    }

    /**
     * Le seuil exact : 7 caractères refusés, 8 acceptés.
     *
     * On teste toujours la frontière PRÉCISE d'une règle, jamais des valeurs
     * lointaines. C'est là que se logent les erreurs classiques du type « < » écrit
     * à la place de « <= », qui décalent la limite d'un cran sans qu'on le voie.
     */
    public function test_la_limite_de_longueur_est_bien_a_huit_caracteres(): void
    {
        $this->assertFalse($this->policy()->isValid('Abcdef1'));  // 7
        $this->assertTrue($this->policy()->isValid('Abcdefg1'));  // 8
    }
}
