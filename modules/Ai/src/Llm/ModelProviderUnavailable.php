<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

use RuntimeException;

final class ModelProviderUnavailable extends RuntimeException
{
    public const string UNKNOWN_PROFILE = 'unknown_profile';

    public const string UNKNOWN_DRIVER = 'unknown_driver';

    public const string NOT_CONFIGURED = 'not_configured';

    public const string LIVE_MODEL_DISABLED = 'live_model_disabled';

    public const string FAKE_IN_PRODUCTION = 'fake_in_production';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('The model provider is unavailable: '.$reason);
    }
}
