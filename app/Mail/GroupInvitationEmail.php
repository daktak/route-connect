<?php

namespace App\Mail;

use App\Models\GroupInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class GroupInvitationEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public GroupInvitation $invitation) {}

    public function build(): self
    {
        $acceptUrl = route('group-invitations.accept.show', [
            'invitation' => $this->invitation,
            'token' => $this->invitation->token,
        ]);

        return $this->subject('You are invited to '.$this->invitation->group?->name)
            ->view('emails.group-invitation', [
                'invitation' => $this->invitation,
                'acceptUrl' => $acceptUrl,
                'registerUrl' => route('register', ['redirect' => $acceptUrl]),
                'loginUrl' => route('login', ['redirect' => $acceptUrl]),
            ]);
    }
}
