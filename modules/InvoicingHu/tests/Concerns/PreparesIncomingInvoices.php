<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Concerns;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceGate;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceSync;
use FountainTrade\InvoicingHu\Incoming\IncomingSyncResult;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Support\Facades\Storage;

trait PreparesIncomingInvoices
{
    use PreparesNavKeys;

    protected const string TODAY = '2026-12-18 10:00:00';

    /**
     * @return array{0: int, 1: User, 2: FakeNavOnlineInvoice}
     */
    protected function incomingTenant(bool $flag = true, bool $credentials = true, bool $entitled = true, SystemRole $role = SystemRole::Owner, ?FakeNavOnlineInvoice $fake = null): array
    {
        $this->travelTo(self::TODAY);
        [$tenantId, $user] = $this->navTenant(entitled: $entitled, role: $role);
        $fake ??= $this->fakeNav();
        Storage::fake('s3');

        if ($flag) {
            $this->enableFeature(IncomingInvoiceGate::FLAG, FeatureScope::tenant($tenantId));
        }

        if ($credentials) {
            $this->app->make(NavTechnicalUserSettingsDirectory::class)->save($this->navValues(), NavEnvironment::Test);
        }

        return [$tenantId, $user, $fake];
    }

    protected function incomingSync(int $tenantId, ?string $from = null, ?string $to = null): IncomingSyncResult
    {
        $this->switchTenant($tenantId);

        return $this->app->make(IncomingInvoiceSync::class)->sync(
            $tenantId,
            IncomingInvoiceSync::BY_COMMAND,
            $from === null ? null : CarbonImmutable::parse($from),
            $to === null ? null : CarbonImmutable::parse($to),
        );
    }

    /**
     * @return list<string>
     */
    protected function requestedOperations(FakeNavOnlineInvoice $fake, string $operation): array
    {
        return array_values(array_map(static fn (array $request): string => $request['body'], array_filter($fake->requests, static fn (array $request): bool => $request['operation'] === $operation)));
    }
}
