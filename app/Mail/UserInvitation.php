<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UserInvitation extends Mailable
{
    use Queueable, SerializesModels;

    public string $url;

    public function __construct(public User $user, public string $plainToken)
    {
        $this->url = route('invitation.accept', ['token' => $plainToken]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Undangan Bergabung - '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.user-invitation');
    }
}
