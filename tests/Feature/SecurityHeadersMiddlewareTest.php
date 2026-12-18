<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * SUT: App\Http\Middleware\SecurityHeadersMiddleware
 */
class SecurityHeadersMiddlewareTest extends TestCase
{
    public function test_standard_security_headers_are_attached_to_responses(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_header_is_sent_only_on_https_in_production(): void
    {
        $this->app['env'] = 'production';

        $httpResponse = $this->get('http://localhost/login');
        $httpResponse->assertHeaderMissing('Strict-Transport-Security');

        $httpsResponse = $this->get('https://localhost/login');
        $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
