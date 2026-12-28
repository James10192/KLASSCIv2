<?php

namespace App\Mail\Personnel;

use Illuminate\Mail\Mailable;

final class InvitationPersonnel extends Mailable
{
    public function __construct(public string $ecole, public string $url) {}

    public function build(): self
    {
        return $this->subject('Activez votre compte du personnel KLASSCI')
            ->view('onboarding.invitation-personnel');
    }
}
