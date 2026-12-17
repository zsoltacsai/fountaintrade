<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\TenantSuppliedTaxRates;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderPreflight;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use FountainTrade\Invoicing\Events\InvoiceIssued;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceNumberSeries;
use Illuminate\Support\Facades\DB;

final readonly class IssueInvoice
{
    public function __construct(
        private TenantInvoiceProfileDirectory $sellerProfiles,
        private InvoiceProviderRegistry $providers,
        private InvoiceProviderSettingsDirectory $providerSettings,
        private LegacyProviderPolicy $legacyProviders,
        private VatRateResolver $vatRates,
        private RevertRejectedInvoice $revertRejected,
        private ProviderFailureLog $failures,
        private RecordInvoiceProviderResult $recorder,
        private InvoiceCountryProfileRegistry $countryProfiles,
        private VatCalculator $vat,
    ) {}

    public function issue(Invoice $invoice, string $operationKey, ?int $actorId): InvoiceData
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,128}$/', $operationKey) !== 1) {
            throw InvalidInvoice::operationKeyConflict();
        }

        $selectedProviderCode = $invoice->provider_code ?? $this->providerSettings->currentProviderCode();

        if ($selectedProviderCode !== null) {
            return $this->issueWithProvider($invoice, $operationKey, $actorId, $selectedProviderCode);
        }

        if (! config('invoicing.development_issuer.enabled', false) || ! app()->environment(['local', 'testing'])) {
            throw InvalidInvoice::providerUnavailable();
        }

        $issued = DB::transaction(function () use ($invoice, $operationKey, $actorId): Invoice {
            $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $existingOperation = Invoice::query()->where('operation_key', $operationKey)->first();

            if ($existingOperation !== null) {
                if ($existingOperation->id !== $current->id) {
                    throw InvalidInvoice::operationKeyConflict();
                }

                return $existingOperation->load('lines');
            }

            if ($current->status !== InvoiceStatus::Draft) {
                if ($current->status === InvoiceStatus::Issued) {
                    return $current->load('lines');
                }

                throw InvalidInvoice::alreadyIssued();
            }

            $original = null;

            if ($current->original_invoice_id !== null) {
                $original = Invoice::query()->find($current->original_invoice_id);

                if ($original === null || $original->status !== InvoiceStatus::Issued) {
                    throw InvalidInvoice::originalNotIssued();
                }
            }

            if ($current->seller_snapshot !== null) {
                $sellerSnapshot = InvoiceSellerSnapshot::fromArray($current->seller_snapshot);
            } elseif ($original?->seller_snapshot !== null) {
                $sellerSnapshot = InvoiceSellerSnapshot::fromArray($original->seller_snapshot);
            } else {
                $sellerProfile = $this->sellerProfiles->current();

                if ($sellerProfile === null) {
                    throw InvalidInvoice::missingSellerProfile();
                }

                $sellerSnapshot = InvoiceSellerSnapshot::fromTenantProfile($sellerProfile);
            }

            $issuedAt = now()->toImmutable();
            $year = (int) $issuedAt->format('Y');
            $series = InvoiceNumberSeries::query()->firstOrCreate(
                ['series_year' => $year],
                ['prefix' => sprintf('FT-%d-%d', $current->tenant_id, $year), 'last_number' => 0],
            );
            $series = InvoiceNumberSeries::query()->lockForUpdate()->findOrFail($series->id);
            $nextNumber = $series->last_number + 1;
            $series->forceFill(['last_number' => $nextNumber])->save();

            $current->forceFill([
                'status' => InvoiceStatus::Issued,
                'invoice_type' => $current->invoice_type ?? 'normal',
                'invoice_number' => sprintf('%s-%06d', $series->prefix, $nextNumber),
                'issued_at' => $issuedAt,
                'operation_key' => $operationKey,
                'actor_id' => $actorId,
                'seller_snapshot' => (array) $sellerSnapshot,
            ])->save();

            $event = new InvoiceIssued(
                tenantId: $current->tenant_id,
                invoiceId: $current->id,
                invoiceNumber: $current->invoice_number,
                buyerName: $current->buyer_name,
                currencyCode: $current->currency_code,
                netTotal: $current->net_total,
                vatTotal: $current->vat_total,
                grossTotal: $current->gross_total,
                actorId: $actorId,
                occurredAt: $issuedAt,
            );

            DB::afterCommit(static fn () => event($event));

            return $current->load('lines');
        }, attempts: 3);

        return $issued->toData();
    }

    private function issueWithProvider(Invoice $invoice, string $operationKey, ?int $actorId, string $providerCode): InvoiceData
    {
        $provider = $this->providers->find($providerCode);
        $credentials = $this->providerSettings->credentialsFor($providerCode);

        if ($provider === null || $credentials === null) {
            throw InvalidInvoice::providerUnavailable();
        }

        [$reserved, $shouldSend, $operation] = DB::transaction(function () use ($invoice, $operationKey, $actorId, $providerCode, $provider, $credentials): array {
            $current = Invoice::query()->with('lines')->lockForUpdate()->findOrFail($invoice->id);
            $operation = match (($current->invoice_type ?? InvoiceType::Normal)->value) {
                'modification' => InvoiceOperation::Modification,
                'storno' => InvoiceOperation::Storno,
                default => InvoiceOperation::Issue,
            };
            $existingOperation = Invoice::query()->where('operation_key', $operationKey)->first();

            if ($existingOperation !== null) {
                if ($existingOperation->id !== $current->id) {
                    throw InvalidInvoice::operationKeyConflict();
                }

                return [$existingOperation->load('lines'), false, $operation];
            }

            if ($current->status !== InvoiceStatus::Draft) {
                if (in_array($current->status, [InvoiceStatus::Issued, InvoiceStatus::Uncertain], true)) {
                    return [$current, false, $operation];
                }

                throw InvalidInvoice::alreadyIssued();
            }

            $original = $current->original_invoice_id === null
                ? null
                : Invoice::query()->find($current->original_invoice_id);

            if ($current->original_invoice_id !== null && ($original === null || $original->status !== InvoiceStatus::Issued)) {
                throw InvalidInvoice::originalNotIssued();
            }

            if ($operation === InvoiceOperation::Issue && $this->legacyProviders->isLegacy($providerCode) && $this->legacyProviders->hiddenForCurrentTenant()) {
                throw InvalidInvoice::legacyProviderRetired();
            }

            if (! $this->providers->availableForTenant($provider) || ! $provider->supportsOperation($operation)) {
                throw InvalidInvoice::providerUnavailable();
            }

            if ($original !== null && $original->provider_code !== $providerCode) {
                throw InvalidInvoice::providerUnavailable();
            }

            if ($current->seller_snapshot === null) {
                $profile = $original?->seller_snapshot === null ? $this->sellerProfiles->current() : null;

                if ($profile === null && $original?->seller_snapshot === null) {
                    throw InvalidInvoice::missingSellerProfile();
                }

                $snapshot = $original?->seller_snapshot !== null
                    ? $original->seller_snapshot
                    : (array) InvoiceSellerSnapshot::fromTenantProfile($profile);
            } else {
                $snapshot = $current->seller_snapshot;
            }

            $this->validateVatTreatments($current, $snapshot);

            if (! $provider instanceof InvoiceProviderPreflight) {
                throw InvalidInvoice::providerUnavailable();
            }

            $current->forceFill(['seller_snapshot' => (array) $snapshot]);

            if (! $provider->isLocallyReady(
                $current->load('lines')->toData(),
                $operation,
                $original?->load('lines')->toData(),
                $credentials,
            )) {
                throw InvalidInvoice::providerUnavailable();
            }

            $current->forceFill([
                'status' => InvoiceStatus::Uncertain,
                'invoice_type' => $current->invoice_type ?? 'normal',
                'issue_attempted_at' => now()->toImmutable(),
                'provider_message_code' => null,
                'issued_at' => null,
                'operation_key' => $operationKey,
                'actor_id' => $actorId,
                'provider_code' => $providerCode,
                'seller_snapshot' => $snapshot,
            ])->save();

            return [$current->load('lines'), true, $operation];
        }, attempts: 3);

        if (! $shouldSend) {
            return $reserved->toData();
        }

        $original = $reserved->original_invoice_id === null
            ? null
            : Invoice::query()->with('lines')->findOrFail($reserved->original_invoice_id);

        try {
            if ($provider->isAsync()) {
                $provider->enqueue($reserved->toData(), $operation, $operationKey);
                $result = new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
            } else {
                $result = match ($operation) {
                    InvoiceOperation::Issue => $provider->issue($reserved->toData(), $credentials, $operationKey),
                    InvoiceOperation::Modification => $provider->requestModification($reserved->toData(), $original->toData(), $credentials, $operationKey),
                    InvoiceOperation::Storno => $provider->requestStorno($reserved->toData(), $original->toData(), $credentials, $operationKey),
                };
            }
        } catch (InvoiceProviderRejected $rejection) {
            $reverted = $this->revertRejected->revert($reserved->id, $operationKey);
            $reference = $this->failures->record($reserved, $operation, $rejection, $reverted !== null);

            if ($reverted === null) {
                return Invoice::query()->with('lines')->findOrFail($reserved->id)->toData();
            }

            throw InvalidInvoice::providerRejected($reference);
        } catch (\Throwable $failure) {
            $this->failures->record($reserved, $operation, $failure, false);

            return $reserved->toData();
        }

        $updated = $this->recorder->record($reserved->id, $operationKey, $result);

        return $updated->toData();
    }

    private function validateTenantSuppliedRates(Invoice $invoice, InvoiceSellerSnapshot $seller, InvoiceCountryProfile $profile): void
    {
        if ($profile->readiness($invoice->tenant_id) !== []) {
            throw InvalidInvoice::providerUnavailable();
        }

        $data = $invoice->toData();

        if ($profile->validate(DocumentDraft::fromInvoice($data, $seller)) !== []) {
            throw InvalidInvoice::invalidVatTreatment();
        }

        $groups = [];

        foreach ($data->lines as $line) {
            $key = $line->vatRateBasisPoints.'|'.($line->vatRateCode ?? '');
            $group = $groups[$key] ?? ['bp' => $line->vatRateBasisPoints, 'net' => 0, 'vat' => 0];
            $groups[$key] = ['bp' => $group['bp'], 'net' => $group['net'] + $line->netTotal, 'vat' => $group['vat'] + $line->vatTotal];
        }

        foreach ($groups as $group) {
            if ($group['net'] < 0) {
                continue;
            }

            $expected = $this->vat->fromNet(Money::ofMinor($group['net'], $data->currencyCode), $group['bp'])->vat->amount;

            if ($expected !== $group['vat']) {
                throw InvalidInvoice::invalidVatTreatment();
            }
        }
    }

    /** @param array<string, string|int|null> $sellerSnapshot */
    private function validateVatTreatments(Invoice $invoice, array $sellerSnapshot): void
    {
        if ($invoice->invoice_date === null) {
            throw InvalidInvoice::invalidVatTreatment();
        }

        $seller = InvoiceSellerSnapshot::fromArray($sellerSnapshot);

        $profile = $this->countryProfiles->find($seller->countryCode);

        if ($profile instanceof TenantSuppliedTaxRates) {
            $this->validateTenantSuppliedRates($invoice, $seller, $profile);

            return;
        }

        foreach ($invoice->lines as $line) {
            if ($line->vat_rate_code === null) {
                throw InvalidInvoice::invalidVatTreatment();
            }

            $rate = $this->vatRates->find($seller->countryCode, $line->vat_rate_code, $invoice->invoice_date);

            if ($rate === null || $rate->rateBasisPoints !== $line->vat_rate_basis_points || $rate->treatment === VatTreatment::Unclassified || $rate->treatment !== VatTreatment::tryFrom($line->vat_treatment)) {
                throw InvalidInvoice::invalidVatTreatment();
            }
        }
    }
}
