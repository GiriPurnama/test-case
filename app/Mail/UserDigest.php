<?php

namespace App\Mail;

use App\Models\TestCase;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class UserDigest extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, UatFinding>  $findings
     * @param  Collection<int, TestCase>  $cases
     * @param  Collection<int, UatFinding>  $retests
     */
    public function __construct(
        public User $user,
        public Collection $findings,
        public Collection $cases,
        public Collection $retests = new Collection(),
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ringkasan Harian Anda - '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.user-digest',
            with: [
                'user' => $this->user,
                'findings' => $this->findings,
                'cases' => $this->cases,
                'retests' => $this->retests,
            ],
        );
    }
}
