<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_redirect_sends_the_guest_to_the_provider(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('redirect')
            ->once()
            ->andReturn(new RedirectResponse('https://accounts.google.com/o/oauth2/auth'));

        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);

        $this->get('/auth/google')
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_google_callback_creates_a_user_and_logs_them_in(): void
    {
        $this->fakeGoogleUser();

        $this->get('/auth/google/callback')
            ->assertRedirect('/dashboard');

        $this->assertAuthenticated();

        $user = User::query()->where('email', 'ali@example.com')->first();

        $this->assertNotNull($user);
        $this->assertSame('google-123', $user->google_id);
        $this->assertSame('Ali', $user->name);
        $this->assertSame('https://example.com/avatar.jpg', $user->avatar);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password);
    }

    public function test_google_callback_logs_in_an_existing_user_by_google_id(): void
    {
        $existing = User::factory()->create([
            'email' => 'ali@example.com',
            'google_id' => 'google-123',
        ]);

        $this->fakeGoogleUser();

        $this->get('/auth/google/callback')
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($existing->fresh());
        $this->assertSame(1, User::query()->count());
    }

    public function test_google_callback_links_a_verified_existing_user_and_keeps_their_password(): void
    {
        $existing = User::factory()->create([
            'email' => 'ali@example.com',
            'google_id' => null,
            'avatar' => null,
        ]);
        $passwordHash = $existing->password;

        $this->fakeGoogleUser();

        $this->get('/auth/google/callback')
            ->assertRedirect('/dashboard');

        $existing->refresh();
        $this->assertAuthenticatedAs($existing);
        $this->assertSame('google-123', $existing->google_id);
        $this->assertSame('https://example.com/avatar.jpg', $existing->avatar);
        $this->assertSame($passwordHash, $existing->password);
        $this->assertSame(1, User::query()->count());
    }

    public function test_linking_an_unverified_account_revokes_the_unproven_password(): void
    {
        // Pre-account takeover: an attacker registers the victim's address
        // with their own password and never verifies it.
        $squatted = User::factory()->unverified()->create([
            'email' => 'ali@example.com',
            'password' => 'attacker-password',
            'remember_token' => 'attacker-remember-token',
            'google_id' => null,
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => 'ali@example.com',
            'token' => 'attacker-token',
            'created_at' => now(),
        ]);

        $this->fakeGoogleUser();

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');

        $squatted->refresh();
        $this->assertAuthenticatedAs($squatted);
        $this->assertNull($squatted->password);
        $this->assertNotSame('attacker-remember-token', $squatted->remember_token);
        $this->assertNotNull($squatted->email_verified_at);
        $this->assertSame('google-123', $squatted->google_id);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'ali@example.com']);

        Auth::logout();

        $this->post('/login', ['email' => 'ali@example.com', 'password' => 'attacker-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_google_callback_rejects_an_unverified_google_email(): void
    {
        $existing = User::factory()->create(['email' => 'ali@example.com', 'google_id' => null]);

        $this->fakeGoogleUser(emailVerified: false);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull($existing->fresh()->google_id);
    }

    public function test_google_callback_handles_an_invalid_state(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);

        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_google_callback_regenerates_the_session(): void
    {
        $this->fakeGoogleUser();

        $this->startSession();
        $before = session()->getId();

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');

        $this->assertNotSame($before, session()->getId());
    }

    public function test_authenticated_users_cannot_visit_google_auth_routes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/auth/google')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/auth/google/callback')->assertRedirect('/dashboard');
    }

    private function fakeGoogleUser(bool $emailVerified = true): void
    {
        $googleUser = (new GoogleUser)
            ->setRaw(['sub' => 'google-123', 'email' => 'ali@example.com', 'email_verified' => $emailVerified])
            ->map([
                'id' => 'google-123',
                'name' => 'Ali',
                'email' => 'ali@example.com',
                'avatar' => 'https://example.com/avatar.jpg',
            ]);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);
    }
}
