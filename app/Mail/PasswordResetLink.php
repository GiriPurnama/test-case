<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetLink extends Mailable
{
    use Queueable, SerializesModels;

    public string $url;

    public function __construct(public string $token, public User $user)
    {
        $this->url = route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Atur Ulang Password - '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.password-reset');
    }
}
