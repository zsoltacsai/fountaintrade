<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Mail\TrackedMailReceipt;
use FountainTrade\Core\Contracts\Mail\TrackedMailSender;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Delivery\InvoiceDeliveries;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use FountainTrade\Invoicing\Tests\Fakes\RecordingMailSender;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

trait PreparesInvoiceDeliveries
{
    use StoresInvoicePdfs;

    /**
     * @return array{0: int, 1: User, 2: Invoice}
     */
    private function deliveryTenant(SystemRole $role = SystemRole::Manager, ?int $emailLimit = 100): array
    {
        config(['invoicing.development_issuer.enabled' => true]);
        Storage::fake('s3');
        $this->enableFeature(InvoiceDeliveries::FLAG);
        [$tenantId, $user] = $this->tenantWithMember($role);
        Artisan::call('ft:plans:seed');
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->assignPlanForTenant($tenantId, 'business', actor: 'test');
        $entitlements->enableModuleForTenant($tenantId, InvoiceDeliveries::MODULE);
        $entitlements->setLimitOverrideForTenant($tenantId, InvoiceDeliveries::QUOTA_KEY, $emailLimit, actor: 'test');
        $manager = $role === SystemRole::Manager ? $user : $this->addMember($tenantId, SystemRole::Manager);
        $invoice = $this->storedInvoice($tenantId, $manager, 'delivery');
        $this->actAsTenant($tenantId);

        return [$tenantId, $user, $invoice];
    }

    private function addMember(int $tenantId, SystemRole $role): User
    {
        $user = User::factory()->create();

        DB::table('core_tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('core_model_has_roles')->insert([
            'role_id' => DB::table('core_roles')->whereNull('tenant_id')->where('guard_name', TenantPermissions::GUARD)->where('name', $role->value)->value('id'),
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $user->id,
            'tenant_id' => $tenantId,
        ]);

        return $user;
    }

    private function queuedDelivery(int $tenantId, Invoice $invoice, string $address = 'buyer@example.com', DeliveryStatus $status = DeliveryStatus::Queued, ?string $hash = null): InvoiceDelivery
    {
        $this->actAsTenant($tenantId);

        return InvoiceDelivery::query()->create([
            'invoice_id' => $invoice->id,
            'channel' => 'email',
            'status' => $status,
            'recipient' => $address,
            'recipient_hash' => $hash ?? hash('sha256', $address),
            'subject' => 'Subject',
            'locale' => 'hu',
            'queued_at' => now(),
        ]);
    }

    private function fakeSender(?TrackedMailReceipt $receipt = null): RecordingMailSender
    {
        $sender = new RecordingMailSender($receipt ?? TrackedMailReceipt::tracked('msg_1'));
        $this->app->instance(TrackedMailSender::class, $sender);

        return $sender;
    }
}
