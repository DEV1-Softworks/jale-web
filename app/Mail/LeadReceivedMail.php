<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Lead;
use App\Support\Text;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells a worker that someone asked for a quote.
 *
 * The email carries the visitor's name and a masked phone. The full phone and
 * the message are shown only inside Jale, to the signed-in worker.
 */
final class LeadReceivedMail extends Mailable
{
    public function __construct(private readonly Lead $lead) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: Text::translate('New quote request from :name', ['name' => $this->lead->name]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.lead-received',
            with: [
                'name' => $this->lead->name,
                'maskedPhone' => $this->lead->maskedPhone(),
                'url' => route('leads.show', $this->lead),
            ],
        );
    }
}
