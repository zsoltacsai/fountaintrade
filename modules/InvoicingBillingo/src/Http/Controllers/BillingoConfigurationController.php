<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Http\Controllers;

use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class BillingoConfigurationController
{
    public function __construct(private BillingoTenantMappingDirectory $directory) {}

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
}
