<?php

namespace Tests\Unit\Auth;

use App\Rules\NomPersonne;
use PHPUnit\Framework\TestCase;

/** Unitaire pur : ni base, ni HTTP, ni conteneur. */
class NomPersonneTest extends TestCase
{
    /** @dataProvider nomsAcceptes */
    public function test_les_noms_ivoiriens_sont_acceptes(string $nom): void
    {
        $this->assertTrue((new NomPersonne())->passes('name_pca', $nom), $nom);
    }

    public function nomsAcceptes(): array
    {
        return [
            'majuscules' => ['KOUASSI'],
            'deux prénoms' => ['Jean Marc'],
            'accents' => ['Koné Diabaté'],
            'tréma et cédille' => ['Zoé Françoise'],
            'apostrophe droite' => ["N'Guessan"],
            'apostrophe typographique' => ['N’Dri'],
            'trait d’union' => ['Aya-Marie'],
            'accent combinant' => ["Kone\u{0301}"],
            'une seule lettre' => ['A'],
        ];
    }

    /** @dataProvider nomsRefuses */
    public function test_chiffres_et_caracteres_speciaux_sont_refuses($nom): void
    {
        $this->assertFalse((new NomPersonne())->passes('name_pca', $nom));
    }

    public function nomsRefuses(): array
    {
        return [
            'chiffre' => ['Kouassi2'],
            'que des chiffres' => ['12345'],
            'dollar' => ['Kou$assi'],
            'arobase' => ['jean@marc'],
            'pourcent' => ['50%'],
            'point' => ['Jean.Marc'],
            'balise' => ['<script>'],
            'commence par une apostrophe' => ["'Kouassi"],
            'commence par un tiret' => ['-Aya'],
            'vide' => [''],
            'pas une chaîne' => [['Kouassi']],
        ];
    }
}
