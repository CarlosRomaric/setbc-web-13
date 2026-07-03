<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\SealedArchiveController;
use App\Models\Sealed;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation de SealedArchiveController::getSealed().
 *
 * Comportement figé (encodage des séries de scellés) :
 *  - on récupère les scellés d'un département (lots câblés en dur) triés par `code`,
 *  - on les découpe en paquets de 64,
 *  - pour chaque paquet on construit un entier : bit i = 1 si le i-ème scellé (dans
 *    l'ordre du code) a le statut « USED », puis on renvoie sa valeur hexadécimale.
 *
 * Détails de l'implémentation actuelle capturés ici :
 *  - `code` est un varchar => tri LEXICOGRAPHIQUE (on utilise des codes zero-paddés).
 *  - le 1er scellé du paquet correspond au bit de poids faible (strrev avant bindec).
 *  - un département sans lots renvoie un tableau vide.
 *
 * NB : ces attentes documentent le code TEL QUEL (filet avant refactor Phase 2 :
 * extraction d'un SealEncoder testable unitairement).
 */
class SealedEncodingTest extends TestCase
{
    use DatabaseTransactions;

    /** Lots câblés en dur pour ABIDJAN dans getSealed(). */
    private const LOT_ABIDJAN_A = 'e7bfd3ef-1a49-4f5d-93a5-a09460e99a4e';
    private const LOT_ABIDJAN_B = 'f0dbb9dc-e9bf-41ad-8926-6a45829f69e0';

    private function controller(): SealedArchiveController
    {
        return new SealedArchiveController();
    }

    private function makeSealed(string $code, string $statut, string $lotId = self::LOT_ABIDJAN_A): void
    {
        Sealed::factory()->create([
            'code' => $code,
            'statut' => $statut,
            'lot_id' => $lotId,
        ]);
    }

    public function test_departement_sans_lots_retourne_tableau_vide(): void
    {
        // DALOA n'a aucun lot câblé => aucune série.
        $this->assertSame([], $this->controller()->getSealed('DALOA'));
    }

    public function test_encode_un_paquet_selon_les_statuts(): void
    {
        // codes 1,2,3 : USED, non, USED  => bits 0 et 2 => 0b101 = 5 => "5"
        $this->makeSealed('00001', 'USED');
        $this->makeSealed('00002', 'NO USED');
        $this->makeSealed('00003', 'USED');

        $this->assertSame(['5'], $this->controller()->getSealed('ABIDJAN'));
    }

    public function test_tri_par_code_independant_de_l_ordre_d_insertion(): void
    {
        // Insertion dans le désordre : le résultat doit rester le même (tri par code).
        $this->makeSealed('00003', 'USED');
        $this->makeSealed('00001', 'USED');
        $this->makeSealed('00002', 'NO USED');

        $this->assertSame(['5'], $this->controller()->getSealed('ABIDJAN'));
    }

    public function test_decoupe_en_paquets_de_64(): void
    {
        // 65 scellés : seuls le 1er (paquet 1, bit 0) et le 65e (paquet 2, bit 0) USED.
        for ($i = 1; $i <= 65; $i++) {
            $used = ($i === 1 || $i === 65) ? 'USED' : 'NO USED';
            $this->makeSealed(str_pad((string) $i, 5, '0', STR_PAD_LEFT), $used);
        }

        // Paquet 1 => bit0 = 1 => "1" ; paquet 2 => bit0 = 1 => "1".
        $this->assertSame(['1', '1'], $this->controller()->getSealed('ABIDJAN'));
    }

    public function test_scellés_d_un_autre_lot_sont_ignorés(): void
    {
        // Un scellé d'un lot NON câblé pour ABIDJAN ne doit pas entrer dans la série.
        $this->makeSealed('00001', 'USED');
        $this->makeSealed('00002', 'USED', 'ffffffff-0000-0000-0000-000000000000');

        // Seul le scellé du lot ABIDJAN compte => bit0 => "1".
        $this->assertSame(['1'], $this->controller()->getSealed('ABIDJAN'));
    }
}
