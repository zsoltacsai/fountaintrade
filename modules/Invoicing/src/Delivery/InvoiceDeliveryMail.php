<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

final class InvoiceDeliveryMail extends Mailable
{
    public function __construct(
        public readonly string $mailSubject,
        public readonly string $issuerName,
        public readonly string $invoiceNumber,
        public readonly string $amount,
        public readonly ?string $dueDate,
        public readonly ?string $note,
        public readonly string $mailLocale,
        public readonly string $messageId,
        private readonly string $pdf,
        private readonly ?string $replyToAddress,
    ) {
        $this->locale($mailLocale);
    }

    public function envelope(): Envelope
    {
        $address = (string) config('mail.from.address');

        return new Envelope(
            from: new Address($address, $this->issuerName),
            replyTo: $this->replyToAddress === null ? [] : [new Address($this->replyToAddress, $this->issuerName)],
            subject: $this->mailSubject,
            using: [
                function (Email $message): void {
                    $message->getHeaders()->addIdHeader('Message-ID', $this->messageId);
                },
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'invoicing::mail.invoice',
            with: [
                'issuerName' => $this->issuerName,
                'invoiceNumber' => $this->invoiceNumber,
                'amount' => $this->amount,
                'dueDate' => $this->dueDate,
                'note' => $this->note,
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $this->invoiceNumber), '-.');

        return [
            Attachment::fromData(fn (): string => $this->pdf, ($name === '' ? 'invoice' : $name).'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
