<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

final class SessionCookieTest extends TestCase
{
    public function test_session_defaults_are_strict_and_http_only(): void
    {
        $this->assertSame('strict', config('session.same_site'));
        $this->assertTrue(config('session.http_only'));
    }

    public function test_session_and_xsrf_cookies_are_secure_http_only_and_strict(): void
    {
        config(['session.secure' => true]);

        $response = $this->get('https://localhost/');

        $response->assertOk();

        $session = $response->getCookie((string) config('session.cookie'), decrypt: false);
        $xsrf = $response->getCookie('XSRF-TOKEN', decrypt: false);

        $this->assertInstanceOf(Cookie::class, $session);
        $this->assertTrue($session->isSecure());
        $this->assertTrue($session->isHttpOnly());
        $this->assertSame(Cookie::SAMESITE_STRICT, $session->getSameSite());

        $this->assertInstanceOf(Cookie::class, $xsrf);
        $this->assertTrue($xsrf->isSecure());
        $this->assertSame(Cookie::SAMESITE_STRICT, $xsrf->getSameSite());
    }
}
