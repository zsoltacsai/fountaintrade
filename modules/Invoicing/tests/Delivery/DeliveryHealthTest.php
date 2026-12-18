<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Delivery;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Operations\DeliveryHealth;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Concerns\PreparesInvoiceDeliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DeliveryHealthTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use PreparesInvoiceDeliveries;
    use RefreshDatabase;

    public function test_there_is_no_rate_without_deliveries(): void
    {
        $report = $this->health()->report(CarbonImmutable::now()->subDay());

        $this->assertSame(0, $report->handedOver);
        $this->assertNull($report->bounceRatePercent());
        $this->assertSame([], $report->tenants);
    }

    public function test_bounces_and_complaints_are_counted_against_the_handed_over_mails_per_tenant(): void
    {
        [$tenantA, , $invoiceA] = $this->deliveryTenant();
        [$tenantB, , $invoiceB] = $this->deliveryTenant();

        foreach ([DeliveryStatus::Delivered, DeliveryStatus::Delivered, DeliveryStatus::Sent, DeliveryStatus::Bounced] as $index => $status) {
            $this->queuedDelivery($tenantA, $invoiceA, 'a'.$index.'@example.com', $status);
        }

        $this->queuedDelivery($tenantB, $invoiceB, 'b@example.com', DeliveryStatus::Complained);
        $this->queuedDelivery($tenantB, $invoiceB, 'c@example.com', DeliveryStatus::Queued);
        $this->queuedDelivery($tenantB, $invoiceB, 'd@example.com', DeliveryStatus::Failed);

        $report = $this->health()->report(CarbonImmutable::now()->subDay());

        $this->assertSame(5, $report->handedOver);
        $this->assertSame(2, $report->delivered);
        $this->assertSame(1, $report->bounced);
        $this->assertSame(1, $report->complained);
        $this->assertSame(40.0, $report->bounceRatePercent());
        $this->assertCount(2, $report->tenants);

        $rows = [];

        foreach ($report->tenants as $row) {
            $rows[$row->tenantId] = $row;
        }

        $this->assertSame([4, 1, 0], [$rows[$tenantA]->handedOver, $rows[$tenantA]->bounced, $rows[$tenantA]->complained]);
        $this->assertSame([1, 0, 1], [$rows[$tenantB]->handedOver, $rows[$tenantB]->bounced, $rows[$tenantB]->complained]);
    }

    public function test_deliveries_before_the_window_are_ignored_and_clean_tenants_are_not_listed(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $old = $this->queuedDelivery($tenantId, $invoice, 'old@example.com', DeliveryStatus::Bounced);
        DB::table('invoicingmail_deliveries')->where('id', $old->id)->update(['queued_at' => now()->subDays(3)]);
        $this->queuedDelivery($tenantId, $invoice, 'fresh@example.com', DeliveryStatus::Delivered);

        $report = $this->health()->report(CarbonImmutable::now()->subDay());

        $this->assertSame(1, $report->handedOver);
        $this->assertSame(0, $report->bounced);
        $this->assertSame([], $report->tenants);
    }

    private function health(): DeliveryHealth
    {
        return $this->app->make(DeliveryHealth::class);
    }
}
