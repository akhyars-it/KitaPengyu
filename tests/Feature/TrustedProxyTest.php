<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    use RefreshDatabase;

    public function test_forwarded_https_is_detected_behind_the_proxy(): void
    {
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('/up')->assertOk();

        $this->assertTrue($this->app['request']->isSecure());
    }

    public function test_login_rate_limit_uses_the_real_client_ip_not_the_proxy_ip(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 6) as $attempt) {
            $this->withHeaders(['X-Forwarded-For' => '203.0.113.10'])
                ->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->assertSame('203.0.113.10', $this->app['request']->ip());

        // Another client behind the same proxy is not locked out.
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.20'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }
}
