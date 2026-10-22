<?php

namespace Tests\Feature\Sealed;

use App\Mail\AutoCreatedSealedsReportMail;
use App\Models\Delegation;
use App\Models\Sealed;
use App\Models\SealedFormat;
use App\Models\User;
use App\Services\Sealed\SealedUsage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AutoCreatedSealedsReportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config([
            'sealeds.campaign_codes' => ['2728'],
            'sealeds.hors_plage_marge' => 20000,
            'setbc.notifications.scelles_auto_crees' => ['equipe@example.com'],
        ]);
        Delegation::factory()->create(['identifier' => '13']);
    }

    public function test_les_scelles_crees_a_l_usage_sont_regroupes_par_carnet_et_envoyes(): void
    {
        $this->artisan('sealed:create', ['--delegation' => '13', '--year' => '2728', '--start' => 99970001, '--end' => 99970100]);

        $user = User::factory()->create();
        $usage = app(SealedUsage::class);
        $usage->markUsed($user, '13272899970150'); // carnet 99970101–99970200, juste après le lot
        $usage->markUsed($user, '13272899970199'); // même carnet
        $usage->markUsed($user, '13272899999950'); // ~30 000 au-delà du lot : hors plage
        $usage->markUsed($user, '99272899970001'); // DR inexistante : scellé inconnu

        $this->artisan('sealeds:auto-created-report')->assertExitCode(0);

        Mail::assertSent(AutoCreatedSealedsReportMail::class, function ($mail) {
            $carnets = collect($mail->carnets)->keyBy('premier_code');

            return $mail->hasTo('equipe@example.com')
                && $carnets['13272899970101']['nb'] === 2
                && $carnets['13272899970101']['hors_plage'] === false
                && $carnets['13272899999901']['hors_plage'] === true
                && $mail->inconnus->pluck('code')->contains('99272899970001');
        });
    }

    public function test_un_scelle_rattache_a_un_lot_sort_du_rapport(): void
    {
        app(SealedUsage::class)->markUsed(User::factory()->create(), '13272899980050');

        $this->artisan('sealed:create', ['--delegation' => '13', '--year' => '2728', '--start' => 99980001, '--end' => 99980100]);
        $this->assertNotNull(Sealed::where('code', '13272899980050')->value('lot_id'));

        $this->artisan('sealeds:auto-created-report')->assertExitCode(0);

        Mail::assertNothingSent();
    }

    public function test_deux_longueurs_avec_le_meme_prefixe_ne_sont_pas_regroupees(): void
    {
        foreach ([11, 12] as $length) {
            $first = '2701' . str_pad('1', $length - 4, '0', STR_PAD_LEFT);
            $last = '2701' . str_pad('100', $length - 4, '0', STR_PAD_LEFT);
            SealedFormat::create([
                'code' => 'test_' . $length, 'name' => 'Test ' . $length,
                'length' => $length, 'prefix_length' => 4,
                'regex' => '^2701[0-9]{' . ($length - 4) . '}$',
                'ranges' => [['from' => $first, 'to' => $last]],
            ]);
            Sealed::factory()->create(['code' => $first, 'lot_id' => null, 'auto_created_at' => now()]);
        }
        $this->artisan('sealeds:auto-created-report')->assertExitCode(0);
        Mail::assertSent(AutoCreatedSealedsReportMail::class, function ($mail) {
            $carnets = collect($mail->carnets)->where('prefixe', '2701')->values();

            return $carnets->count() === 2 && $carnets->pluck('nb')->all() === [1, 1]
                && $carnets->pluck('premier_code')->sort(SORT_STRING)->values()->all() === ['270100000001', '27010000001'];
        });
    }
}
