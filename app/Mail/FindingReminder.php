<?php

namespace App\Mail;

use App\Models\UatFinding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FindingReminder extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, UatFinding>  $findings
     */
    public function __construct(
        public Collection $findings,
        public Carbon $date,
        public bool $escalated = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Pengingat SLA Temuan UAT - '.$this->date->format('d/m/Y'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.finding-reminder',
            with: [
                'overdue' => $this->findings->filter(fn (UatFinding $finding) => $finding->due_date?->isPast())->count(),
                'escalated' => $this->escalated,
            ],
        );
    }
}
