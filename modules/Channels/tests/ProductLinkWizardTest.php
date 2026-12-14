<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductArchived;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Import\ProductLinkReferenceGuard;
use FountainTrade\Channels\Jobs\ProcessLinkWizardPage;
use FountainTrade\Channels\Models\LinkCandidate;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\SyncRun;
use FountainTrade\Channels\Services\ChannelsDataPurger;
use FountainTrade\Channels\Services\LinkWizard;
use FountainTrade\Channels\Services\LinkWizardRunner;
use FountainTrade\Channels\Services\LinkWriter;
use FountainTrade\Channels\Services\ProductLinks;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ProductLinkWizardTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    private LinkWizard $wizard;

    private LinkWizardRunner $runner;

    /**
     * @param  list<RemoteProduct>  $remote
     */
    private function world(array $remote, ?ConnectorFailureReason $failure = null, ?int $retryAfter = null): void
    {
        $scenario = new StoreScenario(products: $remote);
        $this->prepareConnections($failure === null ? $scenario : $scenario->withFailure($failure, $retryAfter));
        $this->enableFeature('channels.connections');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
        $this->wizard = $this->app->make(LinkWizard::class);
        $this->runner = $this->app->make(LinkWizardRunner::class);
        Queue::fake();
    }

    private function remote(string $id, ?string $sku, ?string $barcode = null, ?string $parent = null): RemoteProduct
    {
        return new RemoteProduct($id, $parent, $sku, 'Shop '.$id, false, null, null, $barcode);
    }

    private function drain(int $runId): int
    {
        $pages = 0;

        while ($this->runner->processPage($runId)->more) {
            $pages++;
        }

        return $pages + 1;
    }

    public function test_the_wizard_sorts_the_store_products_into_four_groups_and_sends_nothing(): void
    {
        $this->world([
            $this->remote('r1', 'SKU-A'),
            $this->remote('r2', ''),
            $this->remote('r3', 'DUP'),
            $this->remote('r4', 'DUP'),
            $this->remote('r5', 'ONLY'),
            $this->remote('r6', 'ZZZ', '5901234123457'),
            $this->remote('r7', 'ARCH'),
        ]);
        $this->catalogProduct($this->tenantId, 'SKU-A');
        $this->catalogProduct($this->tenantId, 'DUP');
        $this->catalogProduct($this->tenantId, 'BC', '5901234123457');
        $this->catalogProduct($this->tenantId, 'LONELY');
        $this->catalogProduct($this->tenantId, 'ARCH', null, true);

        $run = $this->wizard->start($this->connectionId);
        $this->drain($run->id);
        $status = $this->wizard->status($run->id);

        $this->assertSame('ready', $status->status);
        $this->assertSame(7, $status->itemsTotal);
        $this->assertSame(2, $status->summary['matched']);
        $this->assertSame(2, $status->summary['shop_only']);
        $this->assertSame(3, $status->summary['ambiguous']);
        $this->assertSame(1, $status->summary['vendolum_only']);

        $matched = $this->wizard->candidates($run->id, 'matched', 1, 50);
        $this->assertSame(['sku', 'barcode'], array_map(static fn ($row): ?string => $row->matchedBy, $matched->rows));
        $this->assertSame(['r2', 'r3', 'r4'], array_map(static fn ($row): string => $row->externalId, $this->wizard->candidates($run->id, 'ambiguous', 1, 50)->rows));

        foreach (['pushStock', 'pushPrices', 'upsertProducts', 'registerWebhooks', 'removeWebhooks'] as $operation) {
            $this->assertSame(0, $this->connector->calls($operation), $operation);
        }
    }

    public function test_approving_links_the_matches_once_and_conflicts_do_not_overwrite(): void
    {
        $this->world([$this->remote('r1', 'SKU-A'), $this->remote('r2', 'SKU-B')]);
        $a = $this->catalogProduct($this->tenantId, 'SKU-A');
        $this->catalogProduct($this->tenantId, 'SKU-B');
        $run = $this->wizard->start($this->connectionId);
        $this->drain($run->id);
        $this->app->make(LinkWriter::class)->insert($this->connectionId, $a, 'other', null, null, LinkStatus::Linked, 'manual', null);

        $result = $this->wizard->approve($run->id, null);

        $this->assertSame(1, $result->linked);
        $this->assertSame(1, $result->conflicts);
        $this->assertSame(2, ProductLink::query()->count());
        $this->assertSame('other', ProductLink::query()->where('product_id', $a)->value('external_id'));
        $this->assertSame(0, $this->wizard->approve($run->id, null)->linked);
    }

    public function test_a_manual_link_conflict_is_refused_and_a_product_links_once_per_connection(): void
    {
        $this->world([$this->remote('r1', 'ONLY'), $this->remote('r2', 'OTHER')]);
        $product = $this->catalogProduct($this->tenantId, 'MINE');
        $run = $this->wizard->start($this->connectionId);
        $this->drain($run->id);
        $candidates = $this->wizard->candidates($run->id, 'shop_only', 1, 50)->rows;

        $this->wizard->link($run->id, $candidates[0]->id, $product);

        try {
            $this->wizard->link($run->id, $candidates[1]->id, $product);
            $this->fail('A second link to the same product was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('link_conflict', $exception->reason);
        }

        $this->assertSame(1, ProductLink::query()->count());
        $this->assertSame('manual', ProductLink::query()->value('matched_by'));
    }

    public function test_five_thousand_store_products_are_read_page_by_page_and_resume_after_an_interruption(): void
    {
        $remote = [];

        for ($index = 1; $index <= 5000; $index++) {
            $remote[] = $this->remote('r'.$index, 'S-'.$index);
        }

        $this->world($remote);
        $run = $this->wizard->start($this->connectionId);

        for ($page = 0; $page < 20; $page++) {
            $this->assertTrue($this->runner->processPage($run->id)->more);
        }

        $this->assertSame(2000, LinkCandidate::query()->where('run_id', $run->id)->count());
        $this->assertSame('running', $this->wizard->status($run->id)->status);

        $fresh = $this->app->make(LinkWizardRunner::class);

        while ($fresh->processPage($run->id)->more) {
        }

        $this->assertSame(50, $this->connector->calls('listProducts'));
        $this->assertSame(5000, LinkCandidate::query()->where('run_id', $run->id)->count());
        $this->assertSame(5000, LinkCandidate::query()->where('run_id', $run->id)->distinct()->count('external_id'));
        $this->assertSame(5000, $this->wizard->status($run->id)->summary['shop_only']);
    }

    public function test_cancelling_and_closing_delete_the_temporary_data(): void
    {
        $this->world([$this->remote('r1', 'A'), $this->remote('r2', 'B')]);
        $run = $this->wizard->start($this->connectionId);
        $this->runner->processPage($run->id);
        $this->assertSame(2, LinkCandidate::query()->count());

        $this->assertSame('cancelled', $this->wizard->cancel($run->id)->status);
        $this->assertSame(0, LinkCandidate::query()->count());
        $this->assertFalse($this->runner->processPage($run->id)->more);

        $second = $this->wizard->start($this->connectionId);
        $this->drain($second->id);
        $this->assertSame(2, LinkCandidate::query()->count());
        $this->assertSame('closed', $this->wizard->close($second->id)->status);
        $this->assertSame(0, LinkCandidate::query()->count());
    }

    public function test_a_store_failure_ends_the_run_with_its_reason_and_a_rate_limit_waits(): void
    {
        $this->world([$this->remote('r1', 'A')], ConnectorFailureReason::Unauthorized);
        $run = $this->wizard->start($this->connectionId);

        $this->assertFalse($this->runner->processPage($run->id)->more);
        $failed = $this->wizard->status($run->id);
        $this->assertSame('failed', $failed->status);
        $this->assertSame('unauthorized', $failed->errorCode);
        $this->assertSame(0, LinkCandidate::query()->count());
    }

    public function test_a_rate_limited_page_is_retried_later_without_losing_the_run(): void
    {
        $this->world([$this->remote('r1', 'A')], ConnectorFailureReason::RateLimited, 90);
        $run = $this->wizard->start($this->connectionId);

        $outcome = $this->runner->processPage($run->id);

        $this->assertTrue($outcome->more);
        $this->assertSame(90, $outcome->delaySeconds);
        $this->assertSame('running', $this->wizard->status($run->id)->status);
    }

    public function test_only_one_run_is_active_per_connection_and_a_finished_one_is_replaced(): void
    {
        $this->world([$this->remote('r1', 'A')]);
        $first = $this->wizard->start($this->connectionId);

        try {
            $this->wizard->start($this->connectionId);
            $this->fail('A second running wizard was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('wizard_running', $exception->reason);
        }

        $this->drain($first->id);
        $second = $this->wizard->start($this->connectionId);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('closed', SyncRun::query()->find($first->id)->status);
        $this->assertSame(0, LinkCandidate::query()->where('run_id', $first->id)->count());
    }

    public function test_overlong_values_are_never_truncated_into_matching_data(): void
    {
        $prefix = str_repeat('a', 190);
        $this->world([
            $this->remote('r1', $prefix.'1'),
            $this->remote('r2', $prefix.'2'),
            new RemoteProduct('r3', null, 'OK', str_repeat('n', 501), false, null),
        ]);
        $run = $this->wizard->start($this->connectionId);
        $this->drain($run->id);

        $rows = $this->wizard->candidates($run->id, 'ambiguous', 1, 50)->rows;

        $this->assertSame(['r1', 'r2', 'r3'], array_map(static fn ($row): string => $row->externalId, $rows));
        $this->assertSame(['sku_too_long', 'sku_too_long', 'name_too_long'], array_map(static fn ($row): ?string => $row->reason, $rows));
        $this->assertNull($rows[0]->externalSku);
        $this->assertNull($rows[0]->matchedProductId);
        $this->assertSame('r3', $rows[2]->name);
        $this->assertSame(0, $this->wizard->status($run->id)->summary['matched']);
        $this->assertSame(0, LinkCandidate::query()->where('external_sku', $prefix)->count());
    }

    public function test_the_link_writer_refuses_an_overlong_sku_instead_of_truncating_it(): void
    {
        $this->world([]);
        $writer = $this->app->make(LinkWriter::class);
        $product = $this->catalogProduct($this->tenantId, 'W');

        try {
            $writer->insert($this->connectionId, $product, 'e1', null, str_repeat('b', 191), LinkStatus::Linked, 'manual', null);
            $this->fail('An overlong SKU was stored.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('sku_too_long', $exception->reason);
        }

        $this->assertSame(0, ProductLink::query()->count());
        $this->assertTrue($writer->insert($this->connectionId, $product, 'e1', null, str_repeat('b', 190), LinkStatus::Linked, 'manual', null));
        $this->assertSame(str_repeat('b', 190), ProductLink::query()->value('external_sku'));
    }

    public function test_the_selection_and_the_page_size_have_upper_bounds(): void
    {
        $this->world([$this->remote('r1', 'A')]);
        $run = $this->wizard->start($this->connectionId);
        $this->drain($run->id);

        try {
            $this->wizard->approve($run->id, range(1, LinkWizard::MAX_SELECTION + 1));
            $this->fail('An oversized selection was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('invalid_selection', $exception->reason);
        }

        $this->assertSame(LinkWizard::MAX_PER_PAGE, $this->wizard->candidates($run->id, 'shop_only', 1, 100000)->perPage);
        $this->assertSame(ProductLinks::MAX_PER_PAGE, $this->app->make(ProductLinks::class)->list($this->connectionId, null, '', 1, 100000)->perPage);
        $this->expectException(InvalidChannelOperation::class);
        $this->app->make(ProductLinks::class)->list($this->connectionId, null, str_repeat('x', ProductLinks::MAX_TERM_LENGTH + 1), 1, 10);
    }

    public function test_the_list_runs_a_constant_number_of_queries(): void
    {
        $this->world([]);
        $links = $this->app->make(ProductLinks::class);
        $writer = $this->app->make(LinkWriter::class);

        $count = function () use ($links): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $links->list($this->connectionId, null, '', 1, 100);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        for ($index = 1; $index <= 3; $index++) {
            $writer->insert($this->connectionId, $this->catalogProduct($this->tenantId, 'L'.$index), 'e'.$index, null, 'L'.$index, LinkStatus::Linked, 'sku', null);
        }

        $count();
        $few = $count();

        for ($index = 4; $index <= 60; $index++) {
            $writer->insert($this->connectionId, $this->catalogProduct($this->tenantId, 'L'.$index), 'e'.$index, null, 'L'.$index, LinkStatus::Linked, 'sku', null);
        }

        $this->assertSame($few, $count());
        $this->assertSame(60, $links->list($this->connectionId, null, '', 1, 100)->total);
        $this->assertSame(5, $few);
    }

    public function test_archiving_or_deleting_a_product_excludes_its_links_and_a_linked_product_is_guarded(): void
    {
        $this->world([]);
        $writer = $this->app->make(LinkWriter::class);
        $archived = $this->catalogProduct($this->tenantId, 'ARCH');
        $deleted = $this->catalogProduct($this->tenantId, 'DEL');
        $kept = $this->catalogProduct($this->tenantId, 'KEEP');

        foreach ([$archived, $deleted, $kept] as $id) {
            $writer->insert($this->connectionId, $id, 'e'.$id, null, null, LinkStatus::Linked, 'sku', null);
        }

        $guard = $this->app->make(ProductLinkReferenceGuard::class);
        $this->assertTrue($guard->isReferenced('products', $kept));
        $this->assertFalse($guard->isReferenced('products', $kept + 1000));
        $this->assertFalse($guard->isReferenced('other', $kept));

        $now = now()->toImmutable();
        event(new ProductArchived($this->tenantId, $archived, 'ARCH', 'x', ProductType::RawMaterial, null, $now));
        event(new ProductDeleted($this->tenantId, $deleted, 'DEL', 'x', ProductType::RawMaterial, null, $now));

        $this->assertSame(LinkStatus::Excluded, ProductLink::query()->where('product_id', $archived)->first()->status);
        $this->assertSame(LinkStatus::Excluded, ProductLink::query()->where('product_id', $deleted)->first()->status);
        $this->assertSame(LinkStatus::Linked, ProductLink::query()->where('product_id', $kept)->first()->status);
    }

    public function test_excluding_a_product_creates_an_excluded_link_without_an_external_id(): void
    {
        $this->world([]);
        $product = $this->catalogProduct($this->tenantId, 'NOSHOP');
        $links = $this->app->make(ProductLinks::class);

        $links->exclude($this->connectionId, $product);
        $links->exclude($this->connectionId, $product);

        $link = ProductLink::query()->sole();
        $this->assertSame(LinkStatus::Excluded, $link->status);
        $this->assertNull($link->external_id);

        $links->remove($link->id);
        $this->assertSame(0, ProductLink::query()->count());
    }

    public function test_the_tenants_data_stays_separate_and_the_purger_removes_it(): void
    {
        $this->world([$this->remote('r1', 'A')]);
        $run = $this->wizard->start($this->connectionId);
        $this->drain($run->id);
        $this->app->make(LinkWriter::class)->insert($this->connectionId, $this->catalogProduct($this->tenantId, 'A'), 'r1', null, null, LinkStatus::Linked, 'sku', null);

        [$other, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($otherOwner);

        foreach ([fn () => $this->wizard->status($run->id), fn () => $this->wizard->approve($run->id, null), fn () => $this->wizard->start($this->connectionId), fn () => $this->app->make(ProductLinks::class)->list($this->connectionId, null, '', 1, 10)] as $call) {
            try {
                $call();
                $this->fail('Another tenant reached the data.');
            } catch (InvalidChannelOperation $exception) {
                $this->assertContains($exception->reason, ['run_not_found', 'connection_not_found']);
            }
        }

        $this->actAsTenant($this->tenantId);
        $this->app->make(ChannelsDataPurger::class)->purge($this->tenantId);

        foreach (['channels_product_links', 'channels_sync_runs', 'channels_link_candidates', 'channels_connections'] as $table) {
            $this->assertSame(0, DB::table($table)->where('tenant_id', $this->tenantId)->count(), $table);
        }
    }

    public function test_the_flag_and_the_permission_are_enforced_at_the_service_entry(): void
    {
        $this->world([$this->remote('r1', 'A')]);
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier);

        try {
            $this->wizard->start($this->connectionId);
            $this->fail('A cashier started the wizard.');
        } catch (AuthorizationException) {
            $this->assertSame(0, SyncRun::query()->count());
        }

        $this->actingAs($this->addMember($this->tenantId, SystemRole::Owner));
        $this->disableFeature('channels.connections');

        try {
            $this->wizard->start($this->connectionId);
            $this->fail('The wizard started with the flag off.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('feature_disabled', $exception->reason);
        }

        $this->expectException(InvalidChannelOperation::class);
        $this->runner->processPage(1);
    }

    public function test_the_queued_job_carries_only_identifiers(): void
    {
        $this->world([$this->remote('r1', 'A')]);

        $this->wizard->start($this->connectionId);

        Queue::assertPushed(ProcessLinkWizardPage::class, function (ProcessLinkWizardPage $job): bool {
            $serialized = serialize($job);

            return $job->tenantId() === $this->tenantId
                && ! str_contains($serialized, 'canary')
                && $job->queue === 'channels';
        });
    }
}
