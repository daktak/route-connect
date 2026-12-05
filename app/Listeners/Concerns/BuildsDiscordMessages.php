<?php

namespace App\Listeners\Concerns;

use App\Jobs\SendDiscordMessage;
use App\Jobs\SendMatrixMessage;
use App\Models\Group;
use App\Models\GroupRide;
use Illuminate\Support\Str;

trait BuildsDiscordMessages
{
    protected function rideName(GroupRide $ride): string
    {
        return $ride->title ?: $ride->route?->name ?: 'Ride #'.$ride->id;
    }

    protected function rideWhen(GroupRide $ride): string
    {
        return $ride->ride_date->timezone($ride->timezoneName())->format('D, M j, Y g:i A T');
    }

    /**
     * Build a Discord masked link: [label](url).
     */
    protected function link(string $label, string $url): string
    {
        return '['.$this->escapeLabel($label).']('.$url.')';
    }

    /**
     * Remove line breaks and escape Markdown characters in link labels.
     */
    protected function escapeLabel(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);

        return str_replace(['\\', '[', ']'], ['\\\\', '\[', '\]'], $value);
    }

    protected function commentMessage(string $action, string $title, string $url, string $body): string
    {
        $body = trim((string) preg_replace('/\s+/', ' ', $body));
        $body = str_replace(['@everyone', '@here'], ['@ everyone', '@ here'], $body);
        $body = Str::limit($body, 1500);

        return $action.' '.$this->link($title, $url).":\n> ".$body;
    }

    protected function sendToDiscord(string $content): void
    {
        $this->sendToGlobal($content);
    }

    protected function sendToGlobal(string $content, ?string $event = null): void
    {
        if ($event !== null && ! config("notifications.global.{$event}", true)) {
            return;
        }

        SendDiscordMessage::dispatch($content);
        SendMatrixMessage::dispatch($content);
    }

    protected function sendToGroupMatrix(string $content, ?Group $group, bool $openEvent = false): void
    {
        if (! config('groups.enabled', true) || ! config('groups.matrix_notifications', true) || ! $group || ! $group->matrix_room_id) {
            return;
        }

        if ($openEvent && $group->matrixNotificationsMode() !== 'group_and_open') {
            return;
        }

        SendMatrixMessage::dispatch($content, null, [$group->matrix_room_id]);
    }

    protected function sendToGroupDiscord(string $content, ?Group $group, bool $openEvent = false): void
    {
        if (! config('groups.enabled', true) || ! config('groups.discord_notifications', false) || ! $group || ! $group->discord_webhook_url) {
            return;
        }

        if ($openEvent && $group->discordNotificationsMode() !== 'group_and_open') {
            return;
        }

        SendDiscordMessage::dispatch($content, $group->discord_webhook_url);
    }
}
