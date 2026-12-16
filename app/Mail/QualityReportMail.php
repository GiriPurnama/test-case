<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class QualityReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $metrics
     */
    public function __construct(public array $metrics) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Laporan Kualitas UAT - '.now()->format('d/m/Y'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.quality-report');
    }
}
