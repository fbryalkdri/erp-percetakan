<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_security_headers_cover_login_redirects_and_errors(): void
    {
        foreach (['/login', '/orders', '/missing-page'] as $url) {
            $response = $this->get($url);
            $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $policy = $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("frame-ancestors 'none'", $policy);
            $this->assertStringContainsString("script-src 'self'", $policy);
            $this->assertStringNotContainsString('unsafe-inline', $policy);
            $this->assertStringNotContainsString('unsafe-eval', $policy);
        }
    }

    public function test_hsts_is_only_sent_over_https(): void
    {
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_only_cloudflare_can_set_the_client_ip_and_scheme(): void
    {
        $headers = ['HTTP_X_FORWARDED_FOR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https'];
        $this->withServerVariables(['REMOTE_ADDR' => '104.16.0.1'] + $headers)->get('http://localhost/login')->assertHeader('Strict-Transport-Security');
        $this->assertSame('203.0.113.9', request()->ip());
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'] + $headers)->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->assertSame('198.51.100.7', request()->ip());
    }

    public function test_operational_views_do_not_require_inline_styles(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['/', '/orders/create', '/products', '/addons', '/finance', '/rentals', '/calendar', '/appointments'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('style="', false);
        }
    }

    public function test_logout_instructs_the_browser_to_clear_its_drafts(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->post('/logout')->assertSessionHas('clear_order_draft', true);

        $this->get('/login')->assertOk()->assertSee('data-clear-draft="1"', false);
    }
}
