<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Incoming;

use FountainTrade\InvoicingHu\Incoming\IncomingPayloadStore;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class IncomingPayloadStoreTest extends TestCase
{
    private const string XML = '<?xml version="1.0"?><InvoiceData><invoiceNumber>SZ-9</invoiceNumber><supplierName>Beszállító Kft.</supplierName></InvoiceData>';

    public function test_the_stored_object_is_encrypted_and_reads_back_to_the_original_xml(): void
    {
        Storage::fake('s3');
        $store = new IncomingPayloadStore;

        $path = $store->store(7, 'test', '11111111', 'SZ-9', self::XML);

        $this->assertIsString($path);
        $this->assertStringStartsWith('tenants/7/invoicing-hu/incoming/', $path);
        $stored = Storage::disk('s3')->get($path);
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('SZ-9', $stored);
        $this->assertStringNotContainsString('Beszállító', $stored);
        $this->assertStringNotContainsString('InvoiceData', $stored);
        $this->assertStringStartsNotWith("\x1f\x8b", $stored);
        $this->assertSame(self::XML, $store->read($path));
    }

    public function test_a_tampered_or_missing_object_reads_as_nothing(): void
    {
        Storage::fake('s3');
        $store = new IncomingPayloadStore;
        $path = (string) $store->store(7, 'test', '11111111', 'SZ-9', self::XML);

        $this->assertNull($store->read($path.'.missing'));

        Storage::disk('s3')->put($path, substr((string) Storage::disk('s3')->get($path), 0, -8).'AAAAAAAA');
        $this->assertNull($store->read($path));

        Storage::disk('s3')->put($path, 'not an encrypted object');
        $this->assertNull($store->read($path));
    }

    public function test_the_same_invoice_is_stored_at_the_same_key_per_tenant_and_the_tenants_do_not_share_keys(): void
    {
        Storage::fake('s3');
        $store = new IncomingPayloadStore;

        $first = $store->store(1, 'test', '11111111', 'SZ-9', self::XML);
        $again = $store->store(1, 'test', '11111111', 'SZ-9', self::XML);
        $other = $store->store(2, 'test', '11111111', 'SZ-9', self::XML);

        $this->assertSame($first, $again);
        $this->assertNotSame($first, $other);
    }
}
