<?php

namespace App\Mail;

use App\Models\UatFinding;
use App\Models\UatFindingComment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FindingMention extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public UatFinding $finding,
        public UatFindingComment $comment,
        public User $mentionedBy,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mentionedBy->name.' menyebut Anda pada temuan '.$this->finding->title,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.finding-mention',
            with: [
                'finding' => $this->finding,
                'comment' => $this->comment,
                'mentionedBy' => $this->mentionedBy,
            ],
        );
    }
}
