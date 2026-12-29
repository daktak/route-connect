<?php

namespace App\Notifications;

use App\Models\Route;
use App\Models\RouteComment;
use App\Models\User;
use App\Notifications\Concerns\HasEmailNotification;
use App\Notifications\Concerns\HasPushNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class CommentReply extends Notification
{
    public const EMAIL_CATEGORY = 'route_comments';

    use HasEmailNotification, HasPushNotification, Queueable;

    public function __construct(public Route $route, public RouteComment $comment, public User $author) {}

    public function via(object $notifiable): array
    {
        return $this->pushChannels($notifiable);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'comment_reply',
            'route_id' => $this->route->id,
            'comment_id' => $this->comment->id,
            'title' => $this->route->name,
            'comment_body' => $this->comment->content,
            'message' => "{$this->author->name} replied to your comment on \"{$this->route->name}\": ".Str::limit(preg_replace('/\s+/', ' ', trim($this->comment->content)), 120),
            'url' => route('routes.show', $this->route).'#comment-'.$this->comment->id,
        ];
    }
}
