<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Receipts;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use SensitiveParameter;

final class ReceiptMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  list<array{name: string, quantity: string, total: string}>  $lines
     * @param  array{net: string, vat: string, payable: string, rounding: string|null}  $totals
     */
    public function __construct(
        public readonly string $merchantName,
        public readonly string $receiptNumber,
        public readonly string $completedAt,
        public readonly array $lines,
        public readonly array $totals,
        #[SensitiveParameter] public readonly string $receiptUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('pos::mail.receipt.subject', ['merchant' => $this->merchantName, 'number' => $this->receiptNumber]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'pos::mail.receipt',
            with: [
                'merchantName' => $this->merchantName,
                'receiptNumber' => $this->receiptNumber,
                'completedAt' => $this->completedAt,
                'lines' => $this->lines,
                'totals' => $this->totals,
                'receiptUrl' => $this->receiptUrl,
            ],
        );
    }
}
