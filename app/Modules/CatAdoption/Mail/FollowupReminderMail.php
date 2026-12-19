<?php

namespace App\Modules\CatAdoption\Mail;

use App\Modules\CatAdoption\Models\AdoptionFollowup;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** ADP-14: pengingat follow-up adopsi. */
class FollowupReminderMail extends Mailable
{
    public function __construct(
        public readonly AdoptionFollowup $followup,
        public readonly bool $overdue,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->overdue
            ? 'Follow-up adopsi kucingmu sudah terlambat'
            : 'Hari ini jadwal follow-up adopsi kucingmu');
    }

    public function content(): Content
    {
        return new Content(text: 'cat-adoption::emails.followup-reminder');
    }
}
