<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class PasswordlessAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_google_only_user_must_confirm_with_google_before_setting_a_password(): void
    {
        $user = $this->googleOnlyUser();

        $this->actingAs($user)
            ->from('/profile')
            ->put(route('password.update'), ['password' => 'new-Password-123', 'password_confirmation' => 'new-Password-123'])
            ->assertSessionHasErrors('current_password');

        $this->assertNull($user->fresh()->password);
    }

    public function test_after_confirming_with_google_a_password_can_be_set_without_a_current_password(): void
    {
        $user = $this->googleOnlyUser();

        $this->actingAs($user)->get(route('auth.google.confirm'))->assertRedirect();
        $this->fakeGoogleCallback('google-ali');
        $this->actingAs($user)->get(route('auth.google.callback'))
            ->assertRedirect(route('profile.edit', absolute: false))
            ->assertSessionHas('status', 'google-confirmed');

        $this->actingAs($user)
            ->from('/profile')
            ->put(route('password.update'), ['password' => 'new-Password-123', 'password_confirmation' => 'new-Password-123'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($user->fresh()->password);

        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'new-Password-123']);
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_confirming_with_a_different_google_account_is_rejected(): void
    {
        $user = $this->googleOnlyUser();

        $this->actingAs($user)->get(route('auth.google.confirm'));
        $this->fakeGoogleCallback('google-someone-else');

        $this->actingAs($user)->get(route('auth.google.callback'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('google_confirmation');

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_the_callback_without_a_pending_confirmation_just_returns_to_the_dashboard(): void
    {
        $user = $this->googleOnlyUser();
        Socialite::shouldReceive('driver')->never();

        $this->actingAs($user)->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_an_expired_confirmation_no_longer_counts(): void
    {
        $user = $this->googleOnlyUser();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 1])
            ->from('/profile')
            ->put(route('password.update'), ['password' => 'new-Password-123', 'password_confirmation' => 'new-Password-123'])
            ->assertSessionHasErrors('current_password');
    }

    public function test_a_google_only_user_can_delete_their_account_after_confirming(): void
    {
        $user = $this->googleOnlyUser();

        $this->actingAs($user)->from('/profile')->delete('/profile')->assertSessionHasErrors('password');
        $this->assertFalse($user->fresh()->isAnonymised());

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/profile')
            ->assertRedirect('/');

        $this->assertTrue($user->fresh()->isAnonymised());
        $this->assertGuest();
    }

    public function test_users_with_a_password_still_need_their_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from('/profile')
            ->put(route('password.update'), ['password' => 'new-Password-123', 'password_confirmation' => 'new-Password-123'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from('/profile')
            ->delete('/profile')
            ->assertSessionHasErrors('password');
    }

    public function test_the_profile_page_tells_the_ui_which_flow_to_show(): void
    {
        $user = $this->googleOnlyUser();

        $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn ($page) => $page
            ->where('hasPassword', false)
            ->where('canConfirmWithGoogle', true)
            ->where('recentlyConfirmed', false));
    }

    private function googleOnlyUser(): User
    {
        return User::factory()->create(['password' => null, 'google_id' => 'google-ali']);
    }

    private function fakeGoogleCallback(string $googleId): void
    {
        $googleUser = (new GoogleUser)
            ->setRaw(['sub' => $googleId, 'email_verified' => true])
            ->map(['id' => $googleId, 'name' => 'Ali', 'email' => 'ali@example.com']);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }
}
