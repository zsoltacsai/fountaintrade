<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\I18n\Fixtures;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

final class QueuedVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;
}
