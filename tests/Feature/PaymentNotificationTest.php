<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\User;
use App\Notifications\PaymentConfirmedNotification;
use App\Notifications\PaymentPendingNotification;
use App\Notifications\PaymentRejectedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class PaymentNotificationTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_marking_a_share_paid_notifies_the_house_admin(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $participant = $this->createShare($admin, $ali);

        $this->actingAs($ali)
            ->post(route('payments.mark-paid', $participant))
            ->assertRedirect();

        $this->assertSame(1, $admin->unreadNotifications()->count());
        $this->assertSame(0, $ali->unreadNotifications()->count());

        $notification = $admin->unreadNotifications()->first();
        $this->assertSame(PaymentPendingNotification::class, $notification->type);
        $this->assertSame('Water', $notification->data['expense_name']);
        $this->assertSame(1000, $notification->data['amount_sen']);
        $this->assertSame($ali->name, $notification->data['actor_name']);
        $this->assertSame(
            "{$ali->name} marked Water as paid (RM10.00). Waiting for confirmation.",
            $notification->data['message'],
        );
    }

    public function test_confirming_a_payment_notifies_the_housemate(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $participant = $this->createShare($admin, $ali);

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $this->actingAs($admin)
            ->post(route('payments.confirm', $participant))
            ->assertRedirect();

        $this->assertSame(1, $ali->unreadNotifications()->count());

        $notification = $ali->unreadNotifications()->first();
        $this->assertSame(PaymentConfirmedNotification::class, $notification->type);
        $this->assertSame($admin->name, $notification->data['actor_name']);
        $this->assertSame(
            "{$admin->name} confirmed your payment for Water (RM10.00).",
            $notification->data['message'],
        );
    }

    public function test_rejecting_a_payment_notifies_the_housemate(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $participant = $this->createShare($admin, $ali);

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $this->actingAs($admin)
            ->post(route('payments.reject', $participant))
            ->assertRedirect();

        $notification = $ali->unreadNotifications()->first();
        $this->assertSame(PaymentRejectedNotification::class, $notification->type);
        $this->assertSame($admin->name, $notification->data['actor_name']);
        $this->assertSame(
            "{$admin->name} rejected your payment for Water (RM10.00). Please mark it as paid again.",
            $notification->data['message'],
        );
    }

    public function test_unread_notifications_are_shared_on_inertia_and_available_via_json(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $participant = $this->createShare($admin, $ali);

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('unread_notifications', 1)
                ->where('unread_notifications.0.expense_name', 'Water')
                ->where('unread_notifications.0.actor_name', $ali->name)
                ->where(
                    'unread_notifications.0.message',
                    "{$ali->name} marked Water as paid (RM10.00). Waiting for confirmation.",
                ));

        $this->actingAs($admin)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('notifications.0.expense_name', 'Water')
            ->assertJsonPath('notifications.0.amount_sen', 1000)
            ->assertJsonPath('notifications.0.actor_name', $ali->name);
    }

    public function test_a_user_can_mark_their_notification_as_read(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $participant = $this->createShare($admin, $ali);

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $notification = $admin->unreadNotifications()->first();

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('dashboard'));

        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame(0, $admin->fresh()->unreadNotifications()->count());
    }

    public function test_a_user_cannot_mark_someone_elses_notification_as_read(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $participant = $this->createShare($admin, $ali);

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $notification = $admin->unreadNotifications()->first();

        $this->actingAs($ali)
            ->post(route('notifications.read', $notification->id))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    private function createShare(User $admin, User $housemate): ExpenseParticipant
    {
        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Water',
            'category' => 'Water',
            'amount' => '10.00',
            'year_month' => '2026-09',
            'split_method' => 'equal',
            'responsible_user_ids' => [$housemate->id],
        ]);

        return Expense::query()->first()->participants()->where('user_id', $housemate->id)->firstOrFail();
    }
}
