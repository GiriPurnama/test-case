<?php

namespace App\Mail;

use App\Models\TestCase;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TestCaseAssigned extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public TestCase $testCase,
        public User $tester,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Penugasan Test Case - '.($this->testCase->test_id ?: 'TC-'.$this->testCase->id),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.test-case-assigned',
        );
    }
}
