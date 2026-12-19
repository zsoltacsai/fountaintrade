<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http;

use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\ChannelsFeeds\Services\FeedServer;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class StockFeedController
{
    public function __construct(private FeedServer $server) {}

    public function __invoke(string $token): Response
    {
        $profile = $this->server->open($token);

        if ($profile === null || $profile->format !== FeedProfiles::FORMAT_PEPITA_XML) {
            return new JsonResponse(['message' => 'Not found.'], 404);
        }

        return new StreamedResponse(fn () => $this->server->streamStock($profile), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
