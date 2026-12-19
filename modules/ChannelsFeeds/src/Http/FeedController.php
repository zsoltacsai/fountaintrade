<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http;

use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\ChannelsFeeds\Services\FeedServer;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class FeedController
{
    public function __construct(private FeedServer $server) {}

    public function __invoke(string $token, string $extension): Response
    {
        $profile = $this->server->open($token);

        if ($profile === null || (FeedProfiles::EXTENSIONS[$profile->format] ?? null) !== $extension) {
            return new JsonResponse(['message' => 'Not found.'], 404);
        }

        return new StreamedResponse(fn () => $this->server->stream($profile), 200, [
            'Content-Type' => $extension === 'csv' ? 'text/csv; charset=utf-8' : 'application/xml; charset=utf-8',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
