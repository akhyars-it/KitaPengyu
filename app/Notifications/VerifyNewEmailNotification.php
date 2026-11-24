<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

class VerifyNewEmailNotification extends Notification
{
    public function __construct(public string $pendingEmail) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your new email address')
            ->line('You asked to change the email address on your Rumah account to '.$this->pendingEmail.'.')
            ->action('Confirm new email address', $this->verificationUrl($notifiable))
            ->line('Your current email address stays active until you confirm. If you did not ask for this change, you can ignore this email.');
    }

    public function verificationUrl(User $notifiable): string
    {
        return URL::temporarySignedRoute(
            'profile.email.verify',
            now()->addMinutes(Config::get('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($this->pendingEmail),
            ],
        );
    }
}
