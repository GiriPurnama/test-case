<?php

namespace App\Mail;

use App\Models\ManualGuideExport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GuideShareExpiring extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ManualGuideExport $export) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Link Manual Guide akan kedaluwarsa - '.$this->export->title,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.guide-share-expiring',
            with: ['export' => $this->export],
        );
    }
}
