<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Http\Controllers;

use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Services\BillingoConfigurationAudit;
use FountainTrade\InvoicingBillingo\Services\BillingoConfigurationCatalog;
use FountainTrade\InvoicingBillingo\Services\BillingoPartnerVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoSellerProfileVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use FountainTrade\InvoicingBillingo\Services\BillingoVatCodeRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;
use RuntimeException;

final readonly class BillingoConfigurationController
{
    public function __construct(
        private BillingoTenantMappingDirectory $directory,
        private InvoiceDirectory $invoices,
        private InvoiceProviderSettingsDirectory $providerSettings,
        private BillingoConfigurationCatalog $catalog,
        private TenantInvoiceProfileDirectory $sellerProfiles,
        private BillingoSellerProfileVerifier $sellerVerifier,
        private BillingoPartnerVerifier $partnerVerifier,
        private BillingoConfigurationAudit $audit,
    ) {}

    public function catalog(): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $credentials = $this->providerSettings->credentialsFor('billingo');

        if ($credentials === null || ! $credentials->configured()) {
            return response()->json(['message' => __('invoicing-billingo::billingo.catalog.unavailable')], 409);
        }

        try {
            return response()->json($this->catalog->options($credentials));
        } catch (BillingoApiException) {
            return response()->json(['message' => __('invoicing-billingo::billingo.catalog.unavailable')], 502);
        }
    }

    public function partner(int $invoiceId): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $invoice = $this->invoices->find($invoiceId);
        abort_if($invoice === null, 404);

        return response()->json(['partner_id' => $this->directory->partnerIdFor($invoice)]);
    }

    public function savePartner(Request $request, int $invoiceId): JsonResponse|RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $invoice = $this->invoices->find($invoiceId);
        abort_if($invoice === null, 404);
        $validated = $request->validate([
            'partner_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/D'],
            'buyer_name' => ['prohibited'],
            'buyer_tax_number' => ['prohibited'],
            'buyer_fingerprint' => ['prohibited'],
        ]);
        $this->assertPartnerMatches($invoice, $validated['partner_id']);
        $previous = $this->directory->partnerIdFor($invoice);
        $mapping = DB::transaction(function () use ($invoice, $validated, $previous, $request) {
            $mapping = $this->directory->mapBuyer($invoice, $validated['partner_id']);
            $this->audit->record('partner_saved', $request->user()?->id, 'invoicing_invoice', $invoice->id, [
                'previous_partner_id' => $previous,
                'partner_id' => $validated['partner_id'],
            ]);

            return $mapping;
        });

        if (! $request->wantsJson()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing-billingo::billingo.saved')]);

            return back();
        }

        return response()->json(['partner_id' => $mapping->partner_id]);
    }

    public function deletePartner(Request $request, int $invoiceId): JsonResponse|RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $invoice = $this->invoices->find($invoiceId);
        abort_if($invoice === null, 404);
        $previous = $this->directory->partnerIdFor($invoice);
        DB::transaction(function () use ($invoice, $previous, $request): void {
            abort_unless($this->directory->deleteBuyer($invoice), 404);
            $this->audit->record('partner_deleted', $request->user()?->id, 'invoicing_invoice', $invoice->id, [
                'previous_partner_id' => $previous,
            ]);
        });

        if (! $request->wantsJson()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing-billingo::billingo.deleted')]);

            return back();
        }

        return response()->json(status: 204);
    }

    public function settings(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $settings = $this->directory->settings();
        $settingsData = $settings === null ? null : [
            'invoice_block_id' => $settings->invoice_block_id,
            'seller_bank_account_id' => $settings->seller_bank_account_id,
            'seller_verified_at' => $settings->seller_verified_at?->toIso8601String(),
        ];

        if (! $request->wantsJson()) {
            $invoices = $this->invoices->recent(50);

            return Inertia::render('invoicing/billingo/Settings', [
                'settings' => $settingsData,
                'mappings' => array_map(static fn ($mapping): array => [
                    'vat_rate_code' => $mapping->vat_rate_code,
                    'rate_basis_points' => $mapping->rate_basis_points,
                    'billingo_vat_code' => $mapping->billingo_vat_code,
                ], $this->directory->vatMappings()),
                'invoices' => array_map(fn ($invoice): array => [
                    'id' => $invoice->id,
                    'buyer_name' => $invoice->buyerName,
                    'partner_id' => $this->directory->partnerIdFor($invoice),
                ], $invoices),
            ]);
        }

        return response()->json(['settings' => $settingsData]);
    }

    public function verifySeller(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $settings = $this->directory->settings();
        $sellerProfile = $this->sellerProfiles->current();
        $credentials = $this->providerSettings->credentialsFor('billingo');

        if ($settings === null || $sellerProfile === null || $credentials === null || ! $credentials->configured()) {
            return $this->verificationFailure($request, 409, 'unavailable');
        }

        try {
            $fingerprint = $this->sellerVerifier->verify(
                InvoiceSellerSnapshot::fromTenantProfile($sellerProfile),
                $credentials,
                (string) $settings->invoice_block_id,
                (string) $settings->seller_bank_account_id,
            );
            $settings = DB::transaction(function () use ($fingerprint, $request, $settings) {
                $verified = $this->directory->markSellerVerified($fingerprint);
                $this->audit->record('seller_verified', $request->user()?->id, 'billingo_settings', (int) $verified->getKey(), [
                    'invoice_block_id' => $settings->invoice_block_id,
                    'seller_bank_account_id' => $settings->seller_bank_account_id,
                ]);

                return $verified;
            });
        } catch (BillingoApiException) {
            return $this->verificationFailure($request, 502, 'unavailable');
        } catch (RuntimeException) {
            return $this->verificationFailure($request, 422, 'mismatch');
        }

        if ($request->wantsJson()) {
            return response()->json(['seller_verified_at' => $settings->seller_verified_at?->toIso8601String()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing-billingo::billingo.seller_verification.verified')]);

        return back();
    }

    private function assertPartnerMatches(InvoiceData $invoice, string $partnerId): void
    {
        $credentials = $this->providerSettings->credentialsFor('billingo');
        $apiKey = $credentials?->secret('api_key');

        if ($credentials === null || $apiKey === null || trim($apiKey) === '') {
            throw ValidationException::withMessages(['partner_id' => __('invoicing-billingo::billingo.partner.unavailable')]);
        }

        try {
            $mismatch = $this->partnerVerifier->mismatch($invoice, $partnerId, $apiKey);
        } catch (BillingoApiException) {
            throw ValidationException::withMessages(['partner_id' => __('invoicing-billingo::billingo.partner.unavailable')]);
        }

        if ($mismatch !== null) {
            throw ValidationException::withMessages(['partner_id' => __('invoicing-billingo::billingo.partner.mismatch')]);
        }
    }

    private function verificationFailure(Request $request, int $status, string $reason): JsonResponse|RedirectResponse
    {
        $message = match ($reason) {
            'mismatch' => __('invoicing-billingo::billingo.seller_verification.mismatch'),
            default => __('invoicing-billingo::billingo.seller_verification.unavailable'),
        };

        if ($request->wantsJson()) {
            return response()->json(['message' => $message], $status);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }

    public function saveSettings(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $validated = $request->validate([
            'invoice_block_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/D'],
            'seller_bank_account_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/D'],
        ]);
        $previous = $this->directory->settings();
        $settings = DB::transaction(function () use ($validated, $previous, $request) {
            $saved = $this->directory->saveSettings($validated['invoice_block_id'], $validated['seller_bank_account_id']);
            $this->audit->record('settings_saved', $request->user()?->id, 'billingo_settings', (int) $saved->getKey(), [
                'previous_invoice_block_id' => $previous?->invoice_block_id,
                'previous_seller_bank_account_id' => $previous?->seller_bank_account_id,
                'invoice_block_id' => $saved->invoice_block_id,
                'seller_bank_account_id' => $saved->seller_bank_account_id,
            ]);

            return $saved;
        });

        $settingsData = [
            'invoice_block_id' => $settings->invoice_block_id,
            'seller_bank_account_id' => $settings->seller_bank_account_id,
            'seller_verified_at' => $settings->seller_verified_at?->toIso8601String(),
        ];

        if (! $request->wantsJson()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing-billingo::billingo.saved')]);

            return back();
        }

        return response()->json(['settings' => $settingsData]);
    }

    public function vatMappings(): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');

        return response()->json(['mappings' => array_map(static fn ($mapping): array => [
            'vat_rate_code' => $mapping->vat_rate_code,
            'rate_basis_points' => $mapping->rate_basis_points,
            'billingo_vat_code' => $mapping->billingo_vat_code,
            'consistent' => BillingoVatCodeRules::matches($mapping->billingo_vat_code, $mapping->rate_basis_points),
        ], $this->directory->vatMappings())]);
    }

    public function saveVatMapping(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $validated = $request->validate([
            'vat_rate_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/D'],
            'rate_basis_points' => ['required', 'integer', 'between:0,10000'],
            'billingo_vat_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._%-]+$/D'],
        ]);

        try {
            $previous = $this->directory->vatCodeFor($validated['vat_rate_code'], (int) $validated['rate_basis_points']);
            $mapping = DB::transaction(function () use ($validated, $previous, $request) {
                $mapping = $this->directory->mapVatRate($validated['vat_rate_code'], (int) $validated['rate_basis_points'], $validated['billingo_vat_code']);
                $this->audit->record('vat_mapping_saved', $request->user()?->id, 'billingo_vat_mapping', $validated['vat_rate_code'], [
                    'rate_basis_points' => (int) $validated['rate_basis_points'],
                    'previous_billingo_vat_code' => $previous,
                    'billingo_vat_code' => $mapping->billingo_vat_code,
                ]);

                return $mapping;
            });
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['billingo_vat_code' => __('invoicing-billingo::billingo.errors.vat_code_mismatch')]);
        }

        $mappingData = [
            'vat_rate_code' => $mapping->vat_rate_code,
            'rate_basis_points' => $mapping->rate_basis_points,
            'billingo_vat_code' => $mapping->billingo_vat_code,
        ];

        if (! $request->wantsJson()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing-billingo::billingo.saved')]);

            return back();
        }

        return response()->json(['mapping' => $mappingData], 201);
    }

    public function deleteVatMapping(Request $request, string $vatRateCode): JsonResponse|RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        abort_unless(preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $vatRateCode) === 1, 404);
        DB::transaction(function () use ($vatRateCode, $request): void {
            abort_unless($this->directory->deleteVatMapping($vatRateCode), 404);
            $this->audit->record('vat_mapping_deleted', $request->user()?->id, 'billingo_vat_mapping', $vatRateCode);
        });

        if (! $request->wantsJson()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing-billingo::billingo.deleted')]);

            return back();
        }

        return response()->json(status: 204);
    }
}
