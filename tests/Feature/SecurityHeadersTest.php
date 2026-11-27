<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_responses_carry_the_security_headers(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->assertHeaderMissing('X-Powered-By');
    }

    public function test_hsts_is_sent_on_https_requests(): void
    {
        $this->get('https://localhost/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', SecurityHeaders::HSTS);
    }

    public function test_hsts_is_not_sent_on_plain_http_outside_production(): void
    {
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_in_production_even_before_https_is_detected(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->get('http://localhost/login')->assertHeader('Strict-Transport-Security', SecurityHeaders::HSTS);
    }

    public function test_auth_redirects_and_route_errors_get_the_headers_too(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'))->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/expenses/999999')->assertRedirect(route('login'))->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_404s_for_unknown_urls_carry_the_security_headers(): void
    {
        $response = $this->get('https://localhost/this-page-does-not-exist')->assertNotFound();

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->assertHeader('Strict-Transport-Security', SecurityHeaders::HSTS);
        $response->assertHeaderMissing('X-Powered-By');
    }

    public function test_responses_outside_the_web_group_carry_the_headers_too(): void
    {
        $this->get('/up')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_an_existing_content_security_policy_is_preserved(): void
    {
        Route::middleware('web')->get('/_csp-probe', fn () => response('ok')
            ->header('Content-Security-Policy', "default-src 'self'; img-src *"));
        Route::middleware('web')->get('/_csp-framed', fn () => response('ok')
            ->header('Content-Security-Policy', "frame-ancestors 'none'"));

        $this->get('/_csp-probe')->assertHeader('Content-Security-Policy', "default-src 'self'; img-src *; frame-ancestors 'self'");
        $this->get('/_csp-framed')->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
    }

    public function test_headers_a_response_already_set_are_not_overwritten_or_duplicated(): void
    {
        Route::middleware('web')->get('/_xfo-probe', fn () => response('ok')->header('X-Frame-Options', 'DENY'));

        $response = $this->get('/_xfo-probe');

        $response->assertHeader('X-Frame-Options', 'DENY');
        $this->assertCount(1, $response->headers->all('x-frame-options'));
    }

    public function test_x_powered_by_set_by_the_app_is_removed(): void
    {
        Route::middleware('web')->get('/_powered-probe', fn () => response('ok')->header('X-Powered-By', 'PHP/8.4.19'));

        $this->get('/_powered-probe')->assertHeaderMissing('X-Powered-By');
    }
}
