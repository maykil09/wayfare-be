<?php

namespace App\Modules\Invitations\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Encrypted on the queue because the URL contains the plain invitation token.
 */
class TripInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $tripName,
        public readonly string $destination,
        public readonly string $inviterName,
        public readonly string $url,
        public readonly string $expiresOn,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->inviterName} invited you to {$this->tripName}")
            ->line("{$this->inviterName} invited you to join \"{$this->tripName}\", a trip to {$this->destination}.")
            ->action('View invitation', $this->url)
            ->line("This invitation expires on {$this->expiresOn}.");
    }
}
