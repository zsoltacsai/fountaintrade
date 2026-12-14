<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class OwnDocumentImmutabilityTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_the_model_refuses_to_update_or_delete_an_issued_document(): void
    {
        $document = $this->issuedDocument();

        try {
            $document->forceFill(['net_total' => 1])->save();
            $this->fail('An issued document must not be updated.');
        } catch (LogicException) {
        }

        try {
            $document->delete();
            $this->fail('An issued document must not be deleted.');
        } catch (LogicException) {
        }

        $this->assertSame(15, OwnDocument::query()->sole()->net_total);
    }

    public function test_the_database_refuses_a_raw_update_and_a_raw_delete(): void
    {
        $this->issuedDocument();

        foreach ([
            static fn () => DB::table('invoicing_own_documents')->update(['net_total' => 1]),
            static fn () => DB::table('invoicing_own_documents')->update(['payload' => '{}']),
            static fn () => DB::table('invoicing_own_documents')->delete(),
            static fn () => DB::statement('DELETE FROM invoicing_own_documents'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The database must refuse to change an issued document.');
            } catch (QueryException) {
            }
        }

        $document = OwnDocument::query()->sole();
        $this->assertSame(15, $document->net_total);
        $this->assertSame(hash('sha256', $document->payload), $document->payload_sha256);
    }

    private function issuedDocument(): OwnDocument
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'immutable');
        $this->app->make(OwnInvoiceProvider::class)->issue(
            $this->invoiceData(id: $invoiceId, tenantId: $tenantId),
            new InvoiceProviderCredentials('own', []),
            'immutable',
        );

        return OwnDocument::query()->sole();
    }
}
