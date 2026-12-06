<?php

namespace App\Notifications;

use App\Models\GroupRide;
use App\Models\RideInvitation;
use App\Notifications\Concerns\HasEmailNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class RideInvited extends Notification
{
    public const EMAIL_CATEGORY = 'ride_invitations';

    use HasEmailNotification, Queueable;

    public function __construct(public GroupRide $ride, public RideInvitation $invitation) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => 'Ride invitation',
            'message' => 'You were invited to a ride.',
            'ride_id' => $this->ride->id,
            'invitation_id' => $this->invitation->id,
            'url' => route('rides.show', $this->ride),
        ];
    }
}
