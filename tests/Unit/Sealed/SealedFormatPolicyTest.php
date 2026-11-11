<?php

namespace Tests\Unit\Sealed;

use App\Services\Sealed\SealedFormatPolicy;
use App\Services\Sealed\SealedFormatRegistry;
use App\Models\Agribusiness;
use App\Models\SealedFormatAuthorization;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SealedFormatPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(SealedFormatRegistry::class, function ($mock) {
            $mock->shouldReceive('definitions')->andReturn([]);
        });
    }

    private function cooperativeAutorisee(): Agribusiness
    {
        return (new Agribusiness())->setRelation('sealedFormatAuthorizations', collect([
            new SealedFormatAuthorization(['format' => 'order_year_country_sequence']),
        ]));
    }

    public function test_un_autre_format_de_meme_longueur_exige_sa_propre_autorisation(): void
    {
        $format = config('sealed-formats.order_year_country_sequence');
        $format['regex'] = '^2701[0-9]{7}$';
        config(['sealed-formats.other_order' => $format]);
        $coop = $this->cooperativeAutorisee();
        $policy = new SealedFormatPolicy();
        $this->assertTrue(SealedFormatPolicy::isValid('27010000001'));
        $this->assertTrue($policy->enabled($coop, '25010000001'));
        $this->assertFalse($policy->enabled($coop, '27010000001'));
        $coop->sealedFormatAuthorizations->push(new SealedFormatAuthorization(['format' => 'other_order']));
        $this->assertTrue($policy->enabled($coop, '27010000001'));
        $policy->assertCodes(['25010000001', '27010000001'], $coop);
        $coop->sealedFormatAuthorizations->pop();
        $this->expectException(ValidationException::class);
        $policy->assertCodes(['25010000001', '27010000001'], $coop);
    }

    public function test_la_regex_est_le_seul_critere_de_conformite_du_format(): void
    {
        $format = config('sealed-formats.order_year_country_sequence');
        $format['regex'] = '^2701[0-9]{7}$';
        // D'anciennes bornes persistées ne doivent plus restreindre la nouvelle regex.
        $format['ranges'] = [['from' => '27010000001', 'to' => '27011000000']];
        $this->assertTrue(SealedFormatPolicy::matches('27019999999', $format));
    }

    public function test_les_candidats_de_meme_longueur_sont_filtres_par_la_regex_autorisee(): void
    {
        $allowed = ['length' => 11, 'regex' => '^2501[0-9]{7}$'];
        $this->assertTrue(SealedFormatPolicy::allowsCode('25010000001', [$allowed]));
        $this->assertFalse(SealedFormatPolicy::allowsCode('27010000001', [$allowed]));
        $this->assertFalse(SealedFormatPolicy::allowsCode('2501000000A', [$allowed]));
    }

    public function test_une_regle_regex_ne_peut_pas_etre_attribuee_par_plage(): void
    {
        $this->expectException(ValidationException::class);
        (new SealedFormatPolicy())->assertRange('25010000001', '25012000000', $this->cooperativeAutorisee());
    }

    public function test_la_regex_est_appliquee_au_code_entier(): void
    {
        $format = config('sealed-formats.order_year_country_sequence');
        $format['regex'] = '2501';
        $this->assertFalse(SealedFormatPolicy::matches('25010000001', $format));
    }

    public function test_une_regle_supprimee_reserve_la_longueur_sans_accorder_dacces(): void
    {
        config(['sealed-formats.order_year_country_sequence.active' => false]);
        $coop = $this->cooperativeAutorisee();
        $this->assertTrue(SealedFormatPolicy::isNewFormat('25010000001'));
        $this->assertSame([], (new SealedFormatPolicy())->allowedFormats($coop));
        $this->expectException(ValidationException::class);
        (new SealedFormatPolicy())->assertCodes(['25010000001'], $coop);
    }

    /** @dataProvider codes */
    public function test_plages_confirmees(string $code, bool $valid): void
    {
        $this->assertSame($valid, SealedFormatPolicy::isValid($code));
    }

    public function codes(): array
    {
        return [
            ['25010000001', true], ['25011000000', true],
            ['25011000001', true], ['25012000000', true],
            ['26010000001', true], ['26011000000', true],
            ['26011000001', true], ['26012000000', true],
            ['25010000000', false], ['26010000000', false],
            ['25012000001', false], ['26012000001', false],
            ['24010000001', false], ['27010000001', false],
            ['25020000001', false], ['2501000001', false],
            ['025010000001', false], ['2501000000A', false],
            ["25010000001\n", false], ['10232400039330', false],
        ];
    }
}
