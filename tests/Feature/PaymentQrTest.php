<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class PaymentQrTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_admin_can_upload_a_payment_qr_on_house_settings(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->from(route('house.settings'))
            ->patch(route('house.update'), [
                'name' => $house->name,
                'payment_instructions' => 'DuitNow 012-3456789',
                'payment_qr' => UploadedFile::fake()->image('duitnow.png'),
            ])
            ->assertRedirect(route('house.settings'))
            ->assertSessionHasNoErrors();

        $house->refresh();

        $this->assertNotNull($house->payment_qr_path);
        $this->assertStringStartsWith('payment-qrs/', $house->payment_qr_path);
        Storage::disk(DocumentStorage::DISK)->assertExists($house->payment_qr_path);
        $this->assertSame('DuitNow 012-3456789', $house->payment_instructions);
    }

    public function test_admin_can_replace_a_payment_qr_and_the_old_file_is_deleted(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->uploadQr($admin, $house->name);
        $old = $house->fresh()->payment_qr_path;

        $this->actingAs($admin)
            ->patch(route('house.update'), [
                'name' => $house->name,
                'payment_qr' => UploadedFile::fake()->image('new-qr.jpg'),
            ])
            ->assertSessionHasNoErrors();

        $house->refresh();

        Storage::disk(DocumentStorage::DISK)->assertMissing($old);
        Storage::disk(DocumentStorage::DISK)->assertExists($house->payment_qr_path);
        $this->assertNotSame($old, $house->payment_qr_path);
    }

    public function test_admin_can_remove_a_payment_qr(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->uploadQr($admin, $house->name);
        $path = $house->fresh()->payment_qr_path;

        $this->actingAs($admin)
            ->patch(route('house.update'), [
                'name' => $house->name,
                'remove_payment_qr' => true,
            ])
            ->assertSessionHasNoErrors();

        $house->refresh();

        $this->assertNull($house->payment_qr_path);
        Storage::disk(DocumentStorage::DISK)->assertMissing($path);
    }

    public function test_payment_qr_must_be_an_image(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->from(route('house.settings'))
            ->patch(route('house.update'), [
                'name' => $house->name,
                'payment_qr' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect(route('house.settings'))
            ->assertSessionHasErrors('payment_qr');

        $this->assertNull($house->fresh()->payment_qr_path);
    }

    public function test_housemates_can_view_the_house_payment_qr_but_strangers_cannot(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $stranger = User::factory()->create();
        $this->uploadQr($admin, $house->name);

        $url = route('house.payment-qr');

        $this->actingAs($ali)->get($url)->assertOk()->assertHeader('Cache-Control', 'max-age=86400, private');
        $this->actingAs($admin)->get($url)->assertOk();

        $this->actingAs($stranger)->get($url)->assertRedirect(route('onboarding'));

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_payment_qr_url_is_shared_with_members_on_relevant_pages(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $this->uploadQr($admin, $house->name);
        $house->refresh();

        $expected = app(DocumentStorage::class)->paymentQrUrl($house->payment_qr_path);

        $this->actingAs($ali)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('house.payment_qr_url', $expected)
                ->where('house.payment_instructions', $house->payment_instructions));

        $this->actingAs($admin)
            ->get(route('house.settings'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('houseSettings.payment_qr_url', $expected));
    }

    public function test_housemate_cannot_upload_a_payment_qr(): void
    {
        [, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($ali)
            ->patch(route('house.update'), [
                'name' => $house->name,
                'payment_qr' => UploadedFile::fake()->image('hack.png'),
            ])
            ->assertForbidden();

        $this->assertNull($house->fresh()->payment_qr_path);
    }

    private function uploadQr(User $admin, string $houseName): void
    {
        $this->actingAs($admin)
            ->patch(route('house.update'), [
                'name' => $houseName,
                'payment_qr' => UploadedFile::fake()->image('qr.png'),
            ])
            ->assertSessionHasNoErrors();
    }
}
