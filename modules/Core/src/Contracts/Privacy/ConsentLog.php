<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface ConsentLog
{
    public function record(ConsentChoice $choice): void;

    /**
     * @return list<ConsentRecord>
     */
    public function history(?string $visitorId, ?int $userId, int $limit = 50): array;
}
