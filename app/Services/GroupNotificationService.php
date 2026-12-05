<?php

namespace App\Services;

use App\Jobs\SendDiscordMessage;
use App\Jobs\SendMatrixMessage;
use App\Models\Group;
use App\Support\GroupNotificationEvents;

class GroupNotificationService
{
    public function enabled(Group $group, string $event): bool
    {
        return config('groups.enabled', true) && $group->notificationEnabled($event);
    }

    public function send(
        Group $group,
        string $event,
        string $discordMessage,
        string $matrixMessage,
        bool $openEvent = false
    ): void {
        if (! config('groups.enabled', true) || ! $this->enabled($group, $event)) {
            return;
        }

        $this->sendDiscord($group, $discordMessage, $openEvent);
        $this->sendMatrix($group, $matrixMessage, $openEvent);

        if (! $openEvent && $group->forwardsToSystemNotifications()) {
            $this->sendToSystem($discordMessage, $matrixMessage);
        }
    }

    private function sendToSystem(string $discordMessage, string $matrixMessage): void
    {
        if (trim((string) config('services.discord.webhook_url')) !== '') {
            SendDiscordMessage::dispatch($discordMessage);
        }

        $matrixRooms = (array) config('services.matrix.room_ids', []);
        $matrixConfigured = trim((string) config('services.matrix.homeserver_url')) !== ''
            && trim((string) config('services.matrix.username')) !== ''
            && trim((string) config('services.matrix.password')) !== '';

        if ($matrixConfigured && $matrixRooms !== []) {
            SendMatrixMessage::dispatch($matrixMessage);
        }
    }

    private function sendDiscord(Group $group, string $message, bool $openEvent): void
    {
        if (! config('groups.discord_notifications', false) || ! $group->discord_webhook_url) {
            return;
        }

        if ($openEvent && (! $this->enabled($group, GroupNotificationEvents::OPEN_RIDES) || $group->discordNotificationsMode() !== 'group_and_open')) {
            return;
        }

        SendDiscordMessage::dispatch($message, $group->discord_webhook_url);
    }

    private function sendMatrix(Group $group, string $message, bool $openEvent): void
    {
        if (! config('groups.matrix_notifications', true) || ! $group->matrix_room_id) {
            return;
        }

        if ($openEvent && (! $this->enabled($group, GroupNotificationEvents::OPEN_RIDES) || $group->matrixNotificationsMode() !== 'group_and_open')) {
            return;
        }

        SendMatrixMessage::dispatch($message, null, [$group->matrix_room_id]);
    }
}
