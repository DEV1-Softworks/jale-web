<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\Quote;
use App\Support\Money;
use App\Support\Text;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells a worker what happened to a charge: it was paid, it was paid when
 * nothing was owed, or Pey reports another amount.
 *
 * The email carries the client's name, the quote's title and amounts. No
 * phone, no account and nothing Pey said about the payer.
 */
final class PaymentSettledMail extends Mailable
{
    public function __construct(private readonly Payment $payment) {}

    public function envelope(): Envelope
    {
        $quote = $this->quote();

        return new Envelope(subject: match ($this->notice()) {
            'paid' => Text::translate(':name paid you :amount', ['name' => $this->clientName($quote), 'amount' => Money::format($this->payment->amount_centavos)]),
            default => Text::translate('A payment on ":title" needs your attention', ['title' => $quote->title]),
        });
    }

    public function content(): Content
    {
        $quote = $this->quote();

        return new Content(
            markdown: 'mail.payment-settled',
            with: [
                'notice' => $this->notice(),
                'kind' => $this->payment->kind->label(),
                'clientName' => $this->clientName($quote),
                'title' => $quote->title,
                'amount' => Money::format($this->payment->amount_centavos),
                'paid' => $this->payment->paid_centavos === null ? null : Money::format($this->payment->paid_centavos),
                'fullyPaid' => $quote->status === QuoteStatus::Paid,
                'url' => route('quotes.show', $quote),
            ],
        );
    }

    /**
     * Which of the three messages: `paid`, `extra` (paid when the quote was
     * not waiting for it) or `mismatch`.
     */
    private function notice(): string
    {
        if ($this->payment->status === PaymentStatus::AmountMismatch) {
            return 'mismatch';
        }

        // The timeline says whether the quote moved on with this charge.
        return $this->quote()->paidUnexpectedly($this->payment) ? 'extra' : 'paid';
    }

    private function quote(): Quote
    {
        return $this->payment->quote()->firstOrFail();
    }

    private function clientName(Quote $quote): string
    {
        return $quote->accepted_name ?? $quote->client_name;
    }
}
