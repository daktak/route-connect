<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\Messages\MailMessage;

trait HasEmailNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'] ?? config('app.name'))
            ->line($data['message'] ?? '')
            ->action('View', $data['url'] ?? url('/'));
    }
}
