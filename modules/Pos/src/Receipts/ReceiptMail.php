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
        public readonly DocumentKind $documentKind = DocumentKind::Slip,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->documentKind->text(DocumentTerm::MailSubject, ['merchant' => self::singleLine($this->merchantName), 'number' => self::singleLine($this->receiptNumber)]),
        );
    }

    private static function singleLine(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value));
    }

    public function content(): Content
    {
        return new Content(
            view: 'pos::mail.receipt',
            with: [
                'merchantName' => $this->merchantName,
                'receiptNumber' => $this->receiptNumber,
                'numberLabel' => $this->documentKind->text(DocumentTerm::MailNumber, ['number' => $this->receiptNumber]),
                'linkIntro' => $this->documentKind->text(DocumentTerm::MailLinkIntro),
                'linkLabel' => $this->documentKind->text(DocumentTerm::MailLink),
                'footer' => $this->documentKind->text(DocumentTerm::MailFooter),
                'completedAt' => $this->completedAt,
                'lines' => $this->lines,
                'totals' => $this->totals,
                'receiptUrl' => $this->receiptUrl,
            ],
        );
    }
}
