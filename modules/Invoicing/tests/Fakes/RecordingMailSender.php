<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Fakes;

use Closure;
use FountainTrade\Core\Contracts\Mail\TrackedMailReceipt;
use FountainTrade\Core\Contracts\Mail\TrackedMailSender;
use Illuminate\Mail\Mailable;
use Throwable;

final class RecordingMailSender implements TrackedMailSender
{
    /** @var list<array{0: Mailable, 1: string}> */
    public array $sent = [];

    public ?Throwable $failure = null;

    public ?Throwable $failureAfterSending = null;

    public ?Closure $beforeSending = null;

    public function __construct(private readonly TrackedMailReceipt $receipt) {}

    public function send(Mailable $mailable, string $reference): TrackedMailReceipt
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        if ($this->beforeSending !== null) {
            ($this->beforeSending)();
        }

        $this->sent[] = [$mailable, $reference];

        if ($this->failureAfterSending !== null) {
            throw $this->failureAfterSending;
        }

        return $this->receipt;
    }
}
