<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Audit;

enum AuditOrigin: string
{
    case Ui = 'ui';
    case Api = 'api';
    case Channel = 'channel';
    case Ai = 'ai';
}
