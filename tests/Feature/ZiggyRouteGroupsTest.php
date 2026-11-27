<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;
use Tighten\Ziggy\BladeRouteGenerator;

class ZiggyRouteGroupsTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    /**
     * Pages a signed-out visitor can see, and the route names they may use
     * without being signed in. Welcome links to the dashboard only when a
     * user is signed in (v-if), so that name is allowed to be absent there.
     *
     * @var array<string, list<string>>
     */
    private const GUEST_PAGES = [
        'resources/js/Pages/Welcome.vue' => ['dashboard'],
        'resources/js/Pages/Auth/Login.vue' => [],
        'resources/js/Pages/Auth/Register.vue' => [],
        'resources/js/Pages/Auth/ForgotPassword.vue' => [],
        'resources/js/Pages/Auth/ResetPassword.vue' => [],
        'resources/js/Layouts/GuestLayout.vue' => [],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Ziggy prints its full route list only on the first render in a PHP
        // process (later renders only merge). Production renders once per
        // request; tests render many pages in one process, so reset it.
        BladeRouteGenerator::$generated = false;
    }

    public function test_guests_only_receive_the_public_routes(): void
    {
        $routes = $this->ziggyRouteNames($this->get('/login')->assertOk());

        $this->assertContains('login', $routes);
        $this->assertContains('register', $routes);
        $this->assertContains('password.request', $routes);

        foreach (['dashboard', 'expenses.store', 'payments.confirm', 'deposits.forfeit', 'house.settings', 'housemates.destroy', 'logout'] as $private) {
            $this->assertNotContains($private, $routes, "Guests must not receive the [{$private}] route.");
        }
    }

    public function test_the_welcome_page_also_hides_private_routes_from_guests(): void
    {
        $routes = $this->ziggyRouteNames($this->get('/')->assertOk());

        $this->assertNotContains('expenses.store', $routes);
        $this->assertNotContains('dashboard', $routes);
    }

    public function test_signed_in_users_receive_every_route(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $routes = $this->ziggyRouteNames($this->actingAs($admin)->get('/dashboard')->assertOk());

        foreach (['dashboard', 'expenses.store', 'payments.confirm', 'deposits.forfeit', 'house.settings', 'logout'] as $name) {
            $this->assertContains($name, $routes);
        }
    }

    public function test_every_route_the_guest_pages_use_is_in_the_guest_list(): void
    {
        $guestRoutes = $this->ziggyRouteNames($this->get('/login'));

        foreach (self::GUEST_PAGES as $file => $signedInOnly) {
            preg_match_all("/route\\('([a-z0-9._-]+)'/", file_get_contents(base_path($file)), $matches);

            foreach (array_diff(array_unique($matches[1]), $signedInOnly) as $name) {
                $this->assertContains($name, $guestRoutes, "{$file} uses route('{$name}'), which guests do not receive.");
            }
        }
    }

    public function test_inertia_login_forces_a_full_page_load(): void
    {
        $user = User::factory()->create();

        $this->withHeaders(['X-Inertia' => 'true'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_inertia_login_keeps_the_intended_page(): void
    {
        $user = User::factory()->create();
        $this->get('/profile')->assertRedirect(route('login'));

        $this->withHeaders(['X-Inertia' => 'true'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('profile.edit'));
    }

    public function test_inertia_registration_forces_a_full_page_load(): void
    {
        $this->withHeaders(['X-Inertia' => 'true'])
            ->post('/register', [
                'name' => 'Ali',
                'email' => 'ali@example.com',
                'password' => 'Password-123!',
                'password_confirmation' => 'Password-123!',
            ])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_inertia_logout_forces_a_full_page_load(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withHeaders(['X-Inertia' => 'true'])
            ->post('/logout')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/'));

        $this->assertGuest();
    }

    public function test_inertia_account_deletion_forces_a_full_page_load(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withHeaders(['X-Inertia' => 'true'])
            ->delete('/profile', ['password' => 'password'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/'));

        $this->assertTrue($user->fresh()->isAnonymised());
    }

    public function test_plain_requests_still_get_normal_redirects(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
    }

    /**
     * @return list<string>
     */
    private function ziggyRouteNames(TestResponse $response): array
    {
        BladeRouteGenerator::$generated = false;

        preg_match('/const Ziggy=(\{.*?\});/s', $response->getContent(), $match);
        $this->assertNotEmpty($match, 'The page has no Ziggy route list.');

        return array_keys(json_decode($match[1], true)['routes']);
    }
}
