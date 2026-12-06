<?php

namespace App\Mail;

use App\Models\RideInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class RideInvitationEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public RideInvitation $invitation) {}

    public function build(): self
    {
        $acceptUrl = route('ride-invitations.accept.show', [
            'invitation' => $this->invitation,
            'token' => $this->invitation->token,
        ]);

        $ride = $this->invitation->ride;

        return $this->subject('You are invited to '.($ride?->title ?: $ride?->route?->name))
            ->view('emails.ride-invitation', [
                'invitation' => $this->invitation,
                'acceptUrl' => $acceptUrl,
                'registerUrl' => route('register', ['redirect' => $acceptUrl]),
                'loginUrl' => route('login', ['redirect' => $acceptUrl]),
            ]);
    }
}
