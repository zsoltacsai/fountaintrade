<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class LimitExceeded extends HttpException
{
    private function __construct(
        public readonly string $limitKey,
        public readonly int $limit,
        public readonly int $currentCount,
        string $message,
    ) {
        parent::__construct(403, $message);
    }

    public static function forLimit(string $limitKey, int $limit, int $currentCount): self
    {
        return new self(
            limitKey: $limitKey,
            limit: $limit,
            currentCount: $currentCount,
            message: __('core::entitlements.errors.limit_exceeded', [
                'key' => $limitKey,
                'limit' => $limit,
            ]),
        );
    }

    /**
     * @return array{error: string, limit_key: string, limit: int, current_count: int, message: string}
     */
    public function toArray(): array
    {
        return [
            'error' => 'limit_exceeded',
            'limit_key' => $this->limitKey,
            'limit' => $this->limit,
            'current_count' => $this->currentCount,
            'message' => $this->getMessage(),
        ];
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->expectsJson() && ! $request->is('api/*')) {
            return null;
        }

        return response()->json($this->toArray(), $this->getStatusCode());
    }
}
