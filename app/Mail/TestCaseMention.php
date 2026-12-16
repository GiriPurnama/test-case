<?php

namespace App\Mail;

use App\Models\TestCase;
use App\Models\TestCaseComment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TestCaseMention extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public TestCase $testCase,
        public TestCaseComment $comment,
        public User $mentionedBy,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mentionedBy->name.' menyebut Anda pada test case '.($this->testCase->test_id ?: '#'.$this->testCase->id),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.test-case-mention',
            with: [
                'testCase' => $this->testCase,
                'comment' => $this->comment,
                'mentionedBy' => $this->mentionedBy,
            ],
        );
    }
}
