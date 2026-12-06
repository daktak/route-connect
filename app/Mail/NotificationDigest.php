<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class NotificationDigest extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public array $groups, public string $frequency) {}

    public function build(): self
    {
        return $this->subject('Your '.$this->frequency.' Route Connect summary')
            ->view('emails.digest', [
                'user' => $this->user,
                'groups' => $this->groups,
                'frequency' => $this->frequency,
            ]);
    }
}
