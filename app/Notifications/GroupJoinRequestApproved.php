<?php

namespace App\Notifications;

use App\Models\Group;
use App\Models\GroupJoinRequest;
use App\Notifications\Concerns\HasEmailNotification;
use App\Notifications\Concerns\HasPushNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class GroupJoinRequestApproved extends Notification
{
    public const EMAIL_CATEGORY = 'group_join_request_updates';

    use HasEmailNotification, HasPushNotification, Queueable;

    public function __construct(public Group $group, public GroupJoinRequest $joinRequest) {}

    public function via(object $notifiable): array
    {
        return $this->pushChannels($notifiable);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'group_join_request_approved',
            'group_id' => $this->group->id,
            'join_request_id' => $this->joinRequest->id,
            'status' => $this->joinRequest->status,
            'message' => "Your request to join \"{$this->group->name}\" was approved.",
            'url' => route('groups.show', $this->group),
        ];
    }
}
