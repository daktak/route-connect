<?php

namespace App\Notifications;

use App\Models\GroupInvitation;
use App\Notifications\Concerns\HasEmailNotification;
use App\Notifications\Concerns\HasPushNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class GroupInvitationSent extends Notification
{
    public const EMAIL_CATEGORY = 'group_invitations';

    use HasEmailNotification, HasPushNotification, Queueable;

    public function __construct(public GroupInvitation $invitation) {}

    public function via($notifiable): array
    {
        return $this->pushChannels($notifiable);
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => 'Group invitation',
            'message' => 'You were invited to join a group.',
            'group_id' => $this->invitation->group_id,
            'invitation_id' => $this->invitation->id,
            'url' => route('group-invitations.accept.show', $this->invitation),
        ];
    }
}
