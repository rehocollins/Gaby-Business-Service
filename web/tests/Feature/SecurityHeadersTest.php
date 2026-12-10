<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

/** En-têtes de sécurité envoyés avec chaque réponse. */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private function through(string $url, ?Response $page = null): Response
    {
        $page ??= new Response('ok');

        return (new SecurityHeaders)->handle(Request::create($url), fn () => $page);
    }

    public function test_a_real_page_carries_the_basic_headers_and_no_hsts_over_http(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_the_content_security_policy_is_report_only_and_forbids_inline_scripts_and_plugins(): void
    {
        $policy = (string) $this->through('https://boutique.test/')->headers->get('Content-Security-Policy-Report-Only');

        $this->assertStringContainsString("script-src 'self';", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertNull($this->through('https://boutique.test/')->headers->get('Content-Security-Policy'), 'pas bloquante pour l’instant');
    }

    public function test_a_header_already_set_by_the_page_is_kept(): void
    {
        $response = $this->through('http://boutique.test/', new Response('ok', 200, ['Referrer-Policy' => 'no-referrer']));

        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_hsts_is_sent_only_over_https_in_production_and_never_covers_subdomains(): void
    {
        $this->assertNull($this->through('https://boutique.test/')->headers->get('Strict-Transport-Security'), 'pas en environnement de test');

        $this->app['env'] = 'production';
        $this->assertNull($this->through('http://boutique.test/')->headers->get('Strict-Transport-Security'), 'pas en http');

        $hsts = $this->through('https://boutique.test/')->headers->get('Strict-Transport-Security');
        $this->assertSame('max-age=2592000', $hsts);
        $this->assertStringNotContainsString('includeSubDomains', (string) $hsts);
    }
}
