<?php

namespace App\Listeners;

use App\Events\RideCommentCreated;
use App\Listeners\Concerns\BuildsDiscordMessages;
use App\Models\RideComment;
use App\Notifications\NewRideComment as NewRideCommentNotification;
use App\Notifications\RideCommentReply as RideCommentReplyNotification;
use App\Services\GroupNotificationService;
use App\Support\GroupNotificationEvents;

class NotifyRideCommentCreated
{
    use BuildsDiscordMessages;

    public function handle(RideCommentCreated $event): void
    {
        $ride = $event->ride;
        $comment = $event->comment;
        $author = $event->author;

        $ride->loadMissing(['route', 'organizer', 'group']);

        $notified = [$author->id];

        if ($comment->parent_id) {
            $parent = RideComment::with('user')->find($comment->parent_id);

            if ($parent?->user && ! in_array($parent->user_id, $notified, true)) {
                $parent->user->notify(new RideCommentReplyNotification($ride, $comment, $author));
                $notified[] = $parent->user_id;
            }
        }

        if ($ride->organizer && ! in_array($ride->organizer_id, $notified, true)) {
            $ride->organizer->notify(new NewRideCommentNotification($ride, $comment, $author));
        }

        $action = $comment->parent_id
            ? "{$author->name} replied to a comment on"
            : "{$author->name} commented on";

        $message = $this->commentMessage(
            $action,
            $this->rideName($ride),
            route('rides.show', $ride).'#comment-'.$comment->id,
            $comment->content
        );

        if ($ride->isOpenEvent()) {
            $this->sendToGlobal($message, 'ride_comments');
        }

        if ($ride->group) {
            app(GroupNotificationService::class)->send($ride->group, GroupNotificationEvents::RIDE_COMMENTS, $message, $message, $ride->isOpenEvent());
        }
    }
}
