<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use LogicException;

final class PrivacyRequestClosed extends LogicException
{
    public static function forRequest(int $id): self
    {
        return new self('The privacy request '.$id.' is already closed.');
    }
}
