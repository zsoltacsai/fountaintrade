<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\AddSecurityHeaders;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class SecurityHeadersTest extends TestCase
{
    public function test_pages_carry_the_security_headers(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', AddSecurityHeaders::PERMISSIONS_POLICY)
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeaderMissing('Strict-Transport-Security');

        $policy = $this->policy($response);

        $this->assertSame(["'none'"], $policy['frame-ancestors']);
        $this->assertSame(["'none'"], $policy['object-src']);
        $this->assertSame(["'self'"], $policy['default-src']);
        $this->assertNotContains("'unsafe-inline'", $policy['script-src']);
        $this->assertNotContains("'unsafe-eval'", $policy['script-src']);
    }

    public function test_inline_scripts_carry_the_nonce_of_the_policy(): void
    {
        $response = $this->get('/');

        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policyNonce);
        preg_match_all('/<script(?![^>]*type="application\/json")([^>]*)>/', (string) $response->getContent(), $scripts);

        $this->assertNotEmpty($policyNonce[1] ?? null);
        $this->assertNotEmpty($scripts[1]);

        foreach ($scripts[1] as $attributes) {
            $this->assertStringContainsString('nonce="'.$policyNonce[1].'"', $attributes);
        }

        $this->assertNotSame($policyNonce[1], $this->nonceOf($this->get('/')));
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', AddSecurityHeaders::HSTS);
        $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_error_and_json_responses_carry_the_headers(): void
    {
        $this->getJson('/does-not-exist')
            ->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_the_vite_dev_server_is_allowed_while_running_hot(): void
    {
        $hotFile = storage_path('framework/testing-vite-hot-'.uniqid());
        File::put($hotFile, 'http://localhost:5173');

        $this->withVite();
        Vite::useHotFile($hotFile);

        try {
            $policy = $this->policy($this->get('/'));
        } finally {
            File::delete($hotFile);
        }

        $this->assertContains('http://localhost:5173', $policy['script-src']);
        $this->assertContains('http://localhost:5173', $policy['style-src']);
        $this->assertContains('ws://localhost:5173', $policy['connect-src']);
    }

    public function test_the_production_policy_does_not_allow_the_dev_server(): void
    {
        $policy = $this->policy($this->get('/'));

        foreach ($policy as $sources) {
            $this->assertNotContains('http://localhost:5173', $sources);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function policy(TestResponse $response): array
    {
        $policy = [];

        foreach (explode(';', (string) $response->headers->get('Content-Security-Policy')) as $directive) {
            $parts = preg_split('/\s+/', trim($directive)) ?: [];

            if ($parts !== [] && $parts[0] !== '') {
                $policy[array_shift($parts)] = $parts;
            }
        }

        return $policy;
    }

    private function nonceOf(TestResponse $response): string
    {
        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);

        return $matches[1] ?? '';
    }
}
