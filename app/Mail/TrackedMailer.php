<?php

declare(strict_types=1);

namespace App\Mail;

use App\Mail\Resend\ResendClient;
use FountainTrade\Core\Contracts\Mail\TrackedMailReceipt;
use FountainTrade\Core\Contracts\Mail\TrackedMailSender;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Mail\Mailable;
use InvalidArgumentException;
use Symfony\Component\Mime\Email;

final readonly class TrackedMailer implements TrackedMailSender
{
    public function __construct(private Factory $mail, private Repository $config) {}

    public function send(Mailable $mailable, string $reference): TrackedMailReceipt
    {
        if (preg_match(self::REFERENCE_PATTERN, $reference) !== 1) {
            throw new InvalidArgumentException('The mail reference must be 1 to 128 letters, digits, underscores or dashes.');
        }

        $tracking = $this->config->get('mail.default') === 'resend';

        if ($tracking) {
            $mailable->withSymfonyMessage(static function (Email $message) use ($reference): void {
                $message->getHeaders()->addTextHeader(ResendClient::REFERENCE_HEADER, $reference);
            });
        }

        $sent = $this->mail->mailer()->send($mailable);

        if (! $tracking) {
            return TrackedMailReceipt::untracked();
        }

        $original = $sent?->getSymfonySentMessage()->getOriginalMessage();
        $header = $original instanceof Email ? $original->getHeaders()->get(ResendClient::MESSAGE_ID_HEADER) : null;

        return $header === null ? TrackedMailReceipt::deferred() : TrackedMailReceipt::tracked($header->getBodyAsString());
    }
}
