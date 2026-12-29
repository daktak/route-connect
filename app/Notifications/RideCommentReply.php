<?php

namespace App\Notifications;

use App\Models\GroupRide;
use App\Models\RideComment;
use App\Models\User;
use App\Notifications\Concerns\HasEmailNotification;
use App\Notifications\Concerns\HasPushNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class RideCommentReply extends Notification
{
    public const EMAIL_CATEGORY = 'ride_comments';

    use HasEmailNotification, HasPushNotification, Queueable;

    public function __construct(public GroupRide $ride, public RideComment $comment, public User $author) {}

    public function via(object $notifiable): array
    {
        return $this->pushChannels($notifiable);
    }

    public function toArray(object $notifiable): array
    {
        $title = $this->ride->title ?: $this->ride->route?->name ?: 'Ride #'.$this->ride->id;
        $body = Str::limit(preg_replace('/\s+/', ' ', trim($this->comment->content)), 120);

        return [
            'type' => 'ride_comment_reply',
            'ride_id' => $this->ride->id,
            'comment_id' => $this->comment->id,
            'comment_body' => $this->comment->content,
            'title' => $title,
            'message' => "{$this->author->name} replied to your comment on \"{$title}\": {$body}",
            'url' => route('rides.show', $this->ride).'#comment-'.$this->comment->id,
        ];
    }
}
