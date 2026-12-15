<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use RuntimeException;

final class InvalidStockTake extends RuntimeException
{
    public const string REASON_LINE_REJECTED = 'line_rejected';

    public const string REASON_ARCHIVED_INCREASE = 'archived_increase';

    public const string REASON_LINE_NOT_FOUND = 'line_not_found';

    public function __construct(string $message, public readonly int|string|null $productId = null, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    public static function alreadyOpen(int $locationId): self
    {
        return new self(sprintf('Location [%d] already has an open stock take.', $locationId));
    }

    public static function notOpen(int $stockTakeId): self
    {
        return new self(sprintf('Stock take [%d] is not open.', $stockTakeId));
    }

    public static function negativeCount(string $quantity): self
    {
        return new self(sprintf('The counted quantity [%s] cannot be negative.', $quantity));
    }

    public static function emptyCount(int $stockTakeId): self
    {
        return new self(sprintf('Stock take [%d] has no counted products.', $stockTakeId));
    }

    public static function lineRejected(int $stockTakeId, int|string $productId): self
    {
        return new self(sprintf('The correction of product [%s] in stock take [%d] was rejected.', $productId, $stockTakeId), $productId, self::REASON_LINE_REJECTED);
    }

    public static function archivedIncrease(int|string $productId): self
    {
        return new self(sprintf('The archived product [%s] cannot be counted above its current stock.', $productId), $productId, self::REASON_ARCHIVED_INCREASE);
    }

    public static function lineNotFound(int $stockTakeId, int|string $productId): self
    {
        return new self(sprintf('Stock take [%d] has no line for product [%s].', $stockTakeId, $productId), $productId, self::REASON_LINE_NOT_FOUND);
    }
}
