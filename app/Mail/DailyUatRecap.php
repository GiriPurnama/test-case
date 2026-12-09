<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DailyUatRecap extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, \App\Models\TestCase>  $cases
     */
    public function __construct(
        public Carbon $date,
        public Collection $cases,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Rekap UAT Harian - '.$this->date->format('d/m/Y'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.daily-uat-recap',
        );
    }
}
