<?php

namespace App\Notifications;

use App\Models\GroupRide;
use App\Models\RideInvitation;
use App\Notifications\Concerns\HasEmailNotification;
use App\Notifications\Concerns\HasPushNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class RideInvited extends Notification
{
    public const EMAIL_CATEGORY = 'ride_invitations';

    use HasEmailNotification, HasPushNotification, Queueable;

    public function __construct(public GroupRide $ride, public RideInvitation $invitation) {}

    public function via($notifiable): array
    {
        return $this->pushChannels($notifiable);
    }

    public function toArray($notifiable): array
    {
        $routeName = $this->ride->route?->name;
        $rideName = $this->ride->title ?: ($routeName ?: 'Ride #'.$this->ride->id);
        $message = $this->ride->title && $routeName
            ? "You were invited to ride \"{$this->ride->title}\" using route \"{$routeName}\"."
            : ($routeName
                ? "You were invited to a ride on route \"{$routeName}\"."
                : "You were invited to ride \"{$rideName}\".");

        return [
            'title' => 'Ride invitation: '.$rideName,
            'message' => $message,
            'ride_id' => $this->ride->id,
            'ride_name' => $rideName,
            'route_name' => $routeName,
            'invitation_id' => $this->invitation->id,
            'url' => route('rides.show', $this->ride),
        ];
    }
}
