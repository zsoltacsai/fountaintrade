<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Http\Controllers;

use FountainTrade\Invoicing\Contracts\InvoiceDirectory;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class BillingoConfigurationController
{
    public function __construct(
        private BillingoTenantMappingDirectory $directory,
        private InvoiceDirectory $invoices,
    ) {
    }

    public function partner(int $invoiceId): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $invoice = $this->invoices->find($invoiceId);
        abort_if($invoice === null, 404);

        return response()->json(['partner_id' => $this->directory->partnerIdFor($invoice)]);
    }

    public function savePartner(Request $request, int $invoiceId): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $invoice = $this->invoices->find($invoiceId);
        abort_if($invoice === null, 404);
        $validated = $request->validate(['partner_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/D']]);
        $mapping = $this->directory->mapBuyer($invoice, $validated['partner_id']);

        return response()->json(['partner_id' => $mapping->partner_id]);
    }

    public function deletePartner(int $invoiceId): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $invoice = $this->invoices->find($invoiceId);
        abort_if($invoice === null, 404);
        abort_unless($this->directory->deleteBuyer($invoice), 404);

        return response()->json(status: 204);
    }

    public function settings(): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $settings = $this->directory->settings();

        return response()->json(['settings' => $settings === null ? null : [
            'invoice_block_id' => $settings->invoice_block_id,
            'seller_bank_account_id' => $settings->seller_bank_account_id,
        ]]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $validated = $request->validate([
            'invoice_block_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/D'],
            'seller_bank_account_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/D'],
        ]);
        $settings = $this->directory->saveSettings($validated['invoice_block_id'], $validated['seller_bank_account_id']);

        return response()->json(['settings' => [
            'invoice_block_id' => $settings->invoice_block_id,
            'seller_bank_account_id' => $settings->seller_bank_account_id,
        ]]);
    }

    public function vatMappings(): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');

        return response()->json(['mappings' => array_map(static fn ($mapping): array => [
            'vat_rate_code' => $mapping->vat_rate_code,
            'rate_basis_points' => $mapping->rate_basis_points,
            'billingo_vat_code' => $mapping->billingo_vat_code,
        ], $this->directory->vatMappings())]);
    }

    public function saveVatMapping(Request $request): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $validated = $request->validate([
            'vat_rate_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/D'],
            'rate_basis_points' => ['required', 'integer', 'between:0,10000'],
            'billingo_vat_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._%-]+$/D'],
        ]);
        $mapping = $this->directory->mapVatRate($validated['vat_rate_code'], (int) $validated['rate_basis_points'], $validated['billingo_vat_code']);

        return response()->json(['mapping' => [
            'vat_rate_code' => $mapping->vat_rate_code,
            'rate_basis_points' => $mapping->rate_basis_points,
            'billingo_vat_code' => $mapping->billingo_vat_code,
        ]], 201);
    }

    public function deleteVatMapping(string $vatRateCode): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        abort_unless(preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $vatRateCode) === 1, 404);
        abort_unless($this->directory->deleteVatMapping($vatRateCode), 404);

        return response()->json(status: 204);
    }
}
