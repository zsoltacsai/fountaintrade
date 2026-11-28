<?php

declare(strict_types=1);

namespace LoadTest\Http;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;

final readonly class TenantController
{
    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(): JsonResponse
    {
        $tenants = $this->db->table('lt_tenants')
            ->orderBy('id')
            ->get(['id', 'size', 'product_count', 'sales_per_day', 'registers', 'first_product_id']);

        $lastSale = $this->db->table('lt_sales')->orderByDesc('id')->value('created_at');

        return new JsonResponse(['tenants' => $tenants, 'last_sale_at' => $lastSale]);
    }
}
