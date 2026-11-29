<?php

declare(strict_types=1);

namespace FountainTrade\Core\Mail;

use Carbon\CarbonInterface;
use FountainTrade\Core\Authorization\RoleLabel;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

final class TenantInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $tenantName,
        public readonly string $role,
        #[SensitiveParameter] public readonly string $acceptUrl,
        public readonly CarbonInterface $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('core::invitations.mail.subject', ['tenant' => $this->tenantName]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'core::mail.tenant-invitation',
            with: [
                'tenantName' => $this->tenantName,
                'roleLabel' => RoleLabel::for($this->role),
                'acceptUrl' => $this->acceptUrl,
                'expiresAt' => $this->expiresAt,
            ],
        );
    }
}
