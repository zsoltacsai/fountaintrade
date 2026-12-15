<?php

declare(strict_types=1);

namespace FountainTrade\Core\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class TwoFactorResetMail extends Mailable
{
    public function __construct(public readonly string $tenantName) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('core::members.two_factor_mail.subject'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'core::mail.two-factor-reset',
            with: ['tenantName' => $this->tenantName],
        );
    }
}
