<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Branding;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\InvoicingOwn\Models\OwnInvoicingSetting;
use FountainTrade\InvoicingOwn\Models\OwnLogo;
use FountainTrade\InvoicingOwn\Providers\OwnManagementGate;
use Illuminate\Support\Facades\DB;

final readonly class BrandingManager
{
    public function __construct(
        private TenantContext $tenants,
        private LogoProcessor $logos,
        private AuditLog $audit,
        private OwnManagementGate $management,
    ) {}

    public function current(): Branding
    {
        $setting = OwnInvoicingSetting::query()->first();

        return new Branding(
            $setting?->footer_text,
            $setting?->logo_sha256,
            InvoiceAppearance::tryFrom((string) $setting?->default_appearance) ?? InvoiceAppearance::Electronic,
        );
    }

    /**
     * @throws BrandingRefused
     */
    public function updateTexts(int $actorId, ?string $footerText, InvoiceAppearance $appearance): void
    {
        $this->assertMayManage($actorId);

        $footer = $footerText === null ? null : trim($footerText);

        if ($footer !== null && mb_strlen($footer) > (int) config('invoicing-own.branding.footer_max_length')) {
            throw BrandingRefused::because('footer_too_long');
        }

        $this->save($actorId, ['footer_text' => $footer === '' ? null : $footer, 'default_appearance' => $appearance->value], 'invoicing-own.branding.updated');
    }

    /**
     * @throws BrandingRefused
     */
    public function storeLogo(int $actorId, string $bytes): ProcessedLogo
    {
        $this->assertMayManage($actorId);

        $logo = $this->logos->process($bytes);
        $tenantId = (int) $this->tenants->currentTenantId();

        $this->save(
            $actorId,
            ['logo_sha256' => $logo->sha256],
            'invoicing-own.branding.logo_set',
            ['logo_sha256' => $logo->sha256],
            static function () use ($tenantId, $logo): void {
                DB::table('invoicing_own_logos')->insertOrIgnore([
                    'tenant_id' => $tenantId,
                    'sha256' => $logo->sha256,
                    'mime' => $logo->mime,
                    'width' => $logo->width,
                    'height' => $logo->height,
                    'contents' => $logo->contents,
                    'created_at' => now(),
                ]);
            },
        );

        return $logo;
    }

    /**
     * @throws BrandingRefused
     */
    public function removeLogo(int $actorId): void
    {
        $this->assertMayManage($actorId);

        $this->save($actorId, ['logo_sha256' => null], 'invoicing-own.branding.logo_removed');
    }

    private function assertMayManage(int $actorId): void
    {
        $blocker = $this->management->blocker($actorId);

        if ($blocker !== null) {
            throw BrandingRefused::because($blocker);
        }
    }

    public function logo(string $sha256): ?OwnLogo
    {
        return OwnLogo::query()->where('sha256', $sha256)->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $context
     * @param  (callable(): void)|null  $beforeSave
     */
    private function save(int $actorId, array $attributes, string $action, array $context = [], ?callable $beforeSave = null): void
    {
        $tenantId = (int) $this->tenants->currentTenantId();

        $setting = DB::transaction(function () use ($tenantId, $attributes, $beforeSave): OwnInvoicingSetting {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            if ($beforeSave !== null) {
                $beforeSave();
            }

            $setting = OwnInvoicingSetting::query()->first() ?? new OwnInvoicingSetting;
            $setting->fill($attributes)->save();

            return $setting;
        });

        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'invoicing_own_settings',
            subjectId: $setting->id,
            context: $context,
            occurredAt: now()->toImmutable(),
        ));
    }
}
