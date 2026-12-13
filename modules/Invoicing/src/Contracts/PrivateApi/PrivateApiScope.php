<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

enum PrivateApiScope: string
{
    case InvoicesCreate = 'invoices:create';
    case InvoicesIssue = 'invoices:issue';
    case InvoicesRead = 'invoices:read';

    public function permission(): string
    {
        return match ($this) {
            self::InvoicesCreate => 'invoicing.invoices.manage',
            self::InvoicesIssue => 'invoicing.invoices.issue',
            self::InvoicesRead => 'invoicing.invoices.view',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $scope): string => $scope->value, self::cases());
    }

    /**
     * @return list<string>
     */
    public static function defaults(): array
    {
        return [self::InvoicesCreate->value, self::InvoicesRead->value];
    }
}
