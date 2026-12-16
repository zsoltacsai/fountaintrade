<?php

declare(strict_types=1);

namespace LoadTest\Http;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final readonly class FeedController
{
    private const int CHUNK = 1000;

    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'format' => ['sometimes', 'string', 'in:csv,json,xml'],
        ]);

        $format = (string) ($validated['format'] ?? 'csv');
        $tenantId = ResolveTenant::tenantOf($request);

        if (PHP_SAPI !== 'cli') {
            set_time_limit(120);
        }

        $compressor = deflate_init(ZLIB_ENCODING_GZIP) ?: throw new RuntimeException('zlib deflate is unavailable');
        $checksum = hash_init('sha256');
        $bytes = 0;
        $compressed = 0;
        $products = 0;
        $chunks = 0;
        $cursor = 0;

        $emit = function (string $piece, bool $final = false) use ($compressor, $checksum, &$bytes, &$compressed): void {
            hash_update($checksum, $piece);
            $bytes += strlen($piece);
            $compressed += strlen((string) deflate_add($compressor, $piece, $final ? ZLIB_FINISH : ZLIB_NO_FLUSH));
        };

        $emit($this->header($format));

        do {
            $rows = $this->db->table('lt_products')
                ->join('lt_stock', function ($join): void {
                    $join->on('lt_stock.product_id', '=', 'lt_products.id')
                        ->on('lt_stock.tenant_id', '=', 'lt_products.tenant_id');
                })
                ->where('lt_products.tenant_id', $tenantId)
                ->where('lt_products.id', '>', $cursor)
                ->orderBy('lt_products.id')
                ->limit(self::CHUNK)
                ->get(['lt_products.id', 'lt_products.sku', 'lt_products.barcode', 'lt_products.name', 'lt_products.price', 'lt_products.vat_rate', 'lt_stock.quantity']);

            foreach ($rows as $row) {
                /** @var array{id: int|string, sku: string, barcode: string, name: string, price: int|string, vat_rate: int|string, quantity: int|float|string} $record */
                $record = get_object_vars($row);

                $emit($this->line($format, $record, $products === 0));
                $products++;
                $cursor = (int) $record['id'];
            }

            $chunks += $rows->isEmpty() ? 0 : 1;
        } while ($rows->count() === self::CHUNK);

        $emit($this->footer($format), true);

        return new JsonResponse([
            'format' => $format,
            'products' => $products,
            'chunks' => $chunks,
            'bytes' => $bytes,
            'compressed_bytes' => $compressed,
            'checksum' => hash_final($checksum),
        ]);
    }

    private function header(string $format): string
    {
        return match ($format) {
            'csv' => "id,sku,barcode,name,price,vat_rate,quantity\n",
            'json' => '[',
            default => '<?xml version="1.0" encoding="UTF-8"?><products>',
        };
    }

    private function footer(string $format): string
    {
        return match ($format) {
            'csv' => '',
            'json' => ']',
            default => '</products>',
        };
    }

    /**
     * @param  array{id: int|string, sku: string, barcode: string, name: string, price: int|string, vat_rate: int|string, quantity: int|float|string}  $row
     */
    private function line(string $format, array $row, bool $first): string
    {
        return match ($format) {
            'csv' => sprintf('%d,%s,%s,"%s",%d,%d,%s
', $row['id'], $row['sku'], $row['barcode'], str_replace('"', '""', $row['name']), $row['price'], $row['vat_rate'], $row['quantity']),
            'json' => ($first ? '' : ',').json_encode([
                'id' => (int) $row['id'],
                'sku' => $row['sku'],
                'barcode' => $row['barcode'],
                'name' => $row['name'],
                'price' => (int) $row['price'],
                'vat_rate' => (int) $row['vat_rate'],
                'quantity' => (string) $row['quantity'],
            ], JSON_THROW_ON_ERROR),
            default => sprintf(
                '<product id="%d"><sku>%s</sku><barcode>%s</barcode><name>%s</name><price>%d</price><vat>%d</vat><quantity>%s</quantity></product>',
                $row['id'],
                htmlspecialchars($row['sku'], ENT_XML1),
                htmlspecialchars($row['barcode'], ENT_XML1),
                htmlspecialchars($row['name'], ENT_XML1),
                $row['price'],
                $row['vat_rate'],
                $row['quantity'],
            ),
        };
    }
}
