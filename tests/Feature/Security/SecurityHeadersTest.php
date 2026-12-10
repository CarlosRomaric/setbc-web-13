<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pentest du 09/12/2026, V14 : en-têtes de sécurité HTTP.
 */
class SecurityHeadersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(SecurityHeaders::class)->get('/_test/en-tetes', function () {
            return response('ok');
        });
        Route::middleware(SecurityHeaders::class)->get('/_test/en-tetes-deja-poses', function () {
            return response('ok')->header('X-Frame-Options', 'DENY');
        });
    }

    public function test_les_en_tetes_de_base_sont_poses()
    {
        $this->get('/_test/en-tetes')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy')
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_par_defaut_la_csp_complete_est_en_observation_et_l_anti_iframe_est_applique()
    {
        $response = $this->get('/_test/en-tetes');

        $this->assertSame("frame-ancestors 'self'; object-src 'none'; base-uri 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_csp_enforce_applique_la_politique_complete()
    {
        config(['security_headers.csp.enforce' => true, 'security_headers.csp.report_uri' => '/csp-report']);

        $response = $this->get('/_test/en-tetes');

        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringEndsWith('; report-uri /csp-report', $response->headers->get('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
    }

    public function test_hsts_seulement_en_https_et_sans_sous_domaines_par_defaut()
    {
        $this->get('http://localhost/_test/en-tetes')->assertHeaderMissing('Strict-Transport-Security');

        $this->get('https://localhost/_test/en-tetes')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        config(['security_headers.hsts.include_subdomains' => true]);
        $this->get('https://localhost/_test/en-tetes')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_un_en_tete_deja_pose_par_la_reponse_n_est_pas_ecrase()
    {
        $this->get('/_test/en-tetes-deja-poses')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_desactivable_par_configuration()
    {
        config(['security_headers.enabled' => false]);

        $this->get('/_test/en-tetes')->assertHeaderMissing('X-Frame-Options');
    }
}
