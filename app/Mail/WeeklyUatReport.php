<?php

namespace App\Mail;

use App\Models\TestCase;
use App\Models\UatFinding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class WeeklyUatReport extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  Collection<int, UatFinding>  $findings
     */
    public function __construct(
        public string $periodLabel,
        public Collection $cases,
        public string $attachmentPath,
        public string $attachmentName,
        public Collection $dates,
        public Collection $findings,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Laporan Hasil UAT Terjadwal - '.$this->periodLabel,
        );
    }

    public function content(): Content
    {
        $passed = $this->cases->where('result', TestCase::RESULT_PASSED)->count();
        $failed = $this->cases->where('result', TestCase::RESULT_FAILED)->count();
        $blocked = $this->cases->where('result', TestCase::RESULT_BLOCKED)->count();
        $executed = $passed + $failed + $blocked;

        return new Content(
            view: 'emails.weekly-uat-report',
            with: [
                'passed' => $passed,
                'failed' => $failed,
                'blocked' => $blocked,
                'executed' => $executed,
                'passRate' => $executed > 0 ? round($passed / $executed * 100, 1) : 0,
                'period' => $this->dates->isEmpty()
                    ? '-'
                    : $this->dates->first()->format('d/m/Y').' - '.$this->dates->last()->format('d/m/Y'),
                'openFindings' => $this->findings,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if (! is_file($this->attachmentPath)) {
            return [];
        }

        return [
            Attachment::fromPath($this->attachmentPath)
                ->as($this->attachmentName),
        ];
    }
}
