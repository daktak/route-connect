<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

class InstantNotificationEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Notification $notification, public User $user) {}

    public function build(): self
    {
        if (method_exists($this->notification, 'toMail')) {
            $message = $this->notification->toMail($this->user)->toArray();

            return $this->subject($message['subject'] ?? config('app.name'))
                ->view('emails.mail-message', ['mailMessage' => $message]);
        }

        $data = $this->notification->toArray($this->user);

        return $this->subject($data['title'] ?? config('app.name'))
            ->view('emails.notification', ['data' => $data]);
    }
}
