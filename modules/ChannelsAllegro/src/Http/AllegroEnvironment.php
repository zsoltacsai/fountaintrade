<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro\Http;

final readonly class AllegroEnvironment
{
    public const string ACCEPT = 'application/vnd.allegro.public.v1+json';

    public function __construct(public string $apiHost, public string $authHost, public ?string $clientId, public ?string $clientSecret, public ?string $userAgent) {}

    public static function fromConfig(): self
    {
        $sandbox = config('channels-allegro.environment') === 'sandbox';
        $text = static fn (mixed $value): ?string => is_string($value) && $value !== '' ? $value : null;

        return new self(
            $sandbox ? 'api.allegro.pl.allegrosandbox.pl' : 'api.allegro.pl',
            $sandbox ? 'allegro.pl.allegrosandbox.pl' : 'allegro.pl',
            $text(config('channels-allegro.client_id')),
            $text(config('channels-allegro.client_secret')),
            $text(config('channels-allegro.user_agent')),
        );
    }
}
