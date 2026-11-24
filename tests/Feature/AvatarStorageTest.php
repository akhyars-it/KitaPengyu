<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Avatars;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class AvatarStorageTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Avatars::LEGACY_DISK);
    }

    public function test_profile_pictures_are_stored_on_object_storage_not_the_local_disk(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'profile_picture' => UploadedFile::fake()->image('me.jpg'),
            ])
            ->assertSessionHasNoErrors();

        $path = $user->fresh()->profile_picture;

        $this->assertSame('documents', Avatars::disk());
        $this->assertStringStartsWith('avatars/', $path);
        Storage::disk(Avatars::disk())->assertExists($path);
        $this->assertSame([], Storage::disk(Avatars::LEGACY_DISK)->allFiles());
    }

    public function test_replacing_a_picture_deletes_the_old_one_after_saving(): void
    {
        $user = User::factory()->create();
        $this->upload($user);
        $old = $user->fresh()->profile_picture;

        $this->upload($user);

        Storage::disk(Avatars::disk())->assertMissing($old);
        Storage::disk(Avatars::disk())->assertExists($user->fresh()->profile_picture);
    }

    public function test_shared_props_point_at_the_versioned_avatar_route(): void
    {
        $user = User::factory()->create();
        $this->upload($user);
        $user->refresh();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.profile_picture_url', app(Avatars::class)->url($user))
                ->where('profilePictureUrl', app(Avatars::class)->url($user)));

        $this->assertStringContainsString('/avatars/'.$user->id.'?v=', app(Avatars::class)->url($user));
    }

    public function test_the_owner_and_housemates_can_view_an_avatar_but_strangers_cannot(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $stranger = User::factory()->create();
        $this->upload($ali);

        $url = route('avatars.show', $ali);

        $this->actingAs($ali)->get($url)->assertOk()->assertHeader('Cache-Control', 'max-age=86400, private');
        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($stranger)->get($url)->assertNotFound();

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_former_housemates_can_still_see_each_others_avatars(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $this->upload($admin);

        $this->actingAs($ali)->post(route('house.leave'))->assertRedirect();

        $this->actingAs($ali->fresh())->get(route('avatars.show', $admin))->assertOk();
    }

    public function test_pictures_uploaded_before_the_move_are_still_served(): void
    {
        $user = User::factory()->create(['profile_picture' => 'profile-pictures/legacy.jpg']);
        Storage::disk(Avatars::LEGACY_DISK)->put('profile-pictures/legacy.jpg', 'legacy-bytes');

        $this->actingAs($user)->get(route('avatars.show', $user))->assertOk();
    }

    public function test_a_missing_file_returns_404(): void
    {
        $user = User::factory()->create(['profile_picture' => 'avatars/gone.jpg']);

        $this->actingAs($user)->get(route('avatars.show', $user))->assertNotFound();
    }

    private function upload(User $user): void
    {
        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'profile_picture' => UploadedFile::fake()->image('me.jpg'),
            ])
            ->assertSessionHasNoErrors();
    }
}
