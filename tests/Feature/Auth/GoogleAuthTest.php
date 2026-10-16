<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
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

    public function test_google_callback_links_an_existing_user_matched_by_email(): void
    {
        $existing = User::factory()->unverified()->create([
            'email' => 'ali@example.com',
            'google_id' => null,
            'avatar' => null,
        ]);

        $this->fakeGoogleUser();

        $this->get('/auth/google/callback')
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($existing->fresh());
        $this->assertSame('google-123', $existing->fresh()->google_id);
        $this->assertSame('https://example.com/avatar.jpg', $existing->fresh()->avatar);
        $this->assertNotNull($existing->fresh()->email_verified_at);
        $this->assertSame(1, User::query()->count());
    }

    public function test_authenticated_users_cannot_visit_google_auth_routes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/auth/google')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/auth/google/callback')->assertRedirect('/dashboard');
    }

    private function fakeGoogleUser(): void
    {
        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getId')->andReturn('google-123');
        $googleUser->shouldReceive('getName')->andReturn('Ali');
        $googleUser->shouldReceive('getEmail')->andReturn('ali@example.com');
        $googleUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.jpg');

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);
    }
}
