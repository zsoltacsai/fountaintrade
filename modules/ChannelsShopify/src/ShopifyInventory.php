<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsShopify;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\ChannelsShopify\Http\ShopifyClient;

final readonly class ShopifyInventory
{
    public const string LOCATION_CREDENTIAL = 'location_id';

    private const string SET_QUANTITIES = 'mutation($input: InventorySetQuantitiesInput!) { inventorySetQuantities(input: $input) { userErrors { field message code } } }';

    public function __construct(private ShopifyClient $client) {}

    public static function isGid(mixed $value, string $type): bool
    {
        return is_string($value) && preg_match('#^gid://shopify/'.preg_quote($type, '#').'/\d{1,20}$#', $value) === 1;
    }

    /**
     * @throws ConnectorFailure
     */
    public function locationId(ConnectionAccess $access): string
    {
        if (in_array(self::LOCATION_CREDENTIAL, $access->credentialNames(), true)) {
            $configured = $access->credential(self::LOCATION_CREDENTIAL);

            if (self::isGid($configured, 'Location')) {
                return $configured;
            }

            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $data = $this->client->execute($access, 'query { locations(first: 1, includeInactive: false) { nodes { id } } }');
        $nodes = is_array($data['locations'] ?? null) ? ($data['locations']['nodes'] ?? null) : null;
        $first = is_array($nodes) ? ($nodes[0] ?? null) : null;
        $id = is_array($first) ? ($first['id'] ?? null) : null;

        if (! self::isGid($id, 'Location')) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return (string) $id;
    }

    /**
     * @param  list<array{inventoryItemId: string, quantity: int}>  $quantities
     * @return list<string|null>
     *
     * @throws ConnectorFailure
     */
    public function set(ConnectionAccess $access, string $locationId, array $quantities): array
    {
        $codes = array_fill(0, count($quantities), null);

        if ($quantities === []) {
            return $codes;
        }

        $data = $this->client->execute($access, self::SET_QUANTITIES, ['input' => [
            'name' => 'available',
            'reason' => 'correction',
            'ignoreCompareQuantity' => true,
            'quantities' => array_map(static fn (array $row): array => ['inventoryItemId' => $row['inventoryItemId'], 'locationId' => $locationId, 'quantity' => $row['quantity']], $quantities),
        ]]);

        $payload = $data['inventorySetQuantities'] ?? null;
        $errors = is_array($payload) ? ($payload['userErrors'] ?? null) : null;

        if (! is_array($errors)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return $this->applyErrors($codes, $errors, 'quantities');
    }

    /**
     * @param  list<string|null>  $codes
     * @param  array<mixed>  $errors
     * @return list<string|null>
     */
    public function applyErrors(array $codes, array $errors, string $collection): array
    {
        foreach ($errors as $error) {
            $code = is_array($error) ? $this->errorCode($error) : 'user_error';
            $field = is_array($error) && is_array($error['field'] ?? null) ? array_values($error['field']) : [];
            $position = array_search($collection, $field, true);
            $index = $position === false ? null : ($field[$position + 1] ?? null);

            if (is_string($index) && ctype_digit($index) && array_key_exists((int) $index, $codes)) {
                $codes[(int) $index] ??= $code;

                continue;
            }

            if (is_int($index) && array_key_exists($index, $codes)) {
                $codes[$index] ??= $code;

                continue;
            }

            return array_map(static fn (): string => $code, $codes);
        }

        return $codes;
    }

    /**
     * @param  array<mixed>  $error
     */
    public function errorCode(array $error): string
    {
        $code = $error['code'] ?? null;

        return is_string($code) && preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $code) === 1 ? strtolower($code) : 'user_error';
    }
}
