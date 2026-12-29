<?php

namespace App\Notifications;

use App\Models\Group;
use App\Models\GroupJoinRequest;
use App\Notifications\Concerns\HasEmailNotification;
use App\Notifications\Concerns\HasPushNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class GroupJoinRequested extends Notification
{
    public const EMAIL_CATEGORY = 'group_join_requests';

    use HasEmailNotification, HasPushNotification, Queueable;

    public function __construct(public Group $group, public GroupJoinRequest $joinRequest) {}

    public function via(object $notifiable): array
    {
        return $this->pushChannels($notifiable);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'group_join_requested',
            'group_id' => $this->group->id,
            'join_request_id' => $this->joinRequest->id,
            'requester_id' => $this->joinRequest->user_id,
            'requester_name' => $this->joinRequest->user?->name,
            'status' => $this->joinRequest->status,
            'message' => "{$this->joinRequest->user?->name} requested to join \"{$this->group->name}\"",
            'url' => route('groups.join-requests.index', $this->group),
        ];
    }
}
