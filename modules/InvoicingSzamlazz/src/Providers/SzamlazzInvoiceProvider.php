<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Providers;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderPreflight;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingSzamlazz\Exceptions\UnsupportedInvoiceData;
use FountainTrade\InvoicingSzamlazz\Services\AgentClient;
use FountainTrade\InvoicingSzamlazz\Services\AgentXmlMapper;
use RuntimeException;

final readonly class SzamlazzInvoiceProvider implements InvoiceProvider, InvoiceProviderPreflight
{
    public function __construct(private AgentClient $client, private AgentXmlMapper $mapper) {}

    public function code(): string
    {
        return 'szamlazz';
    }

    public function configurationRules(): array
    {
        return [
            'agent_key' => ['required', 'string', 'min:1', 'max:512'],
            'invoice_prefix' => ['required', 'string', 'regex:/^[A-Z0-9]{1,5}$/'],
        ];
    }

    public function isAsync(): bool
    {
        return false;
    }

    public function issue(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        throw InvoiceProviderRejected::because('unsupported_invoice_data', null, ['provider_issue_disabled_until_account_seller_and_legal_contract_are_verified']);
    }

    public function isLocallyReady(
        InvoiceData $invoice,
        InvoiceOperation $operation,
        ?InvoiceData $original,
        InvoiceProviderCredentials $credentials,
    ): bool {
        $seller = $invoice->seller;

        if (
            $operation !== InvoiceOperation::Issue
            || $original !== null
            || $invoice->status !== InvoiceStatus::Draft
            || $invoice->type !== InvoiceType::Normal
            || ($invoice->providerCode !== null && $invoice->providerCode !== $this->code())
            || $credentials->providerCode !== $this->code()
            || preg_match('/^[A-Z0-9]{1,5}$/', strtoupper(trim($credentials->secret('invoice_prefix') ?? ''))) !== 1
            || $seller === null
            || $invoice->invoiceDate === null
            || trim($seller->legalName) === ''
            || $seller->countryCode !== 'HU'
            || $seller->taxNumber === null
            || trim($seller->taxNumber) === ''
            || trim($seller->postalCode) === ''
            || trim($seller->city) === ''
            || trim($seller->streetName) === ''
            || $seller->streetType === null
            || trim($seller->streetType) === ''
            || $seller->houseNumber === null
            || trim($seller->houseNumber) === ''
        ) {
            return false;
        }

        try {
            if (($credentials->secret('agent_key') ?? '') === '') {
                return false;
            }

            $this->mapper->assertIssueable($invoice);

            return true;
        } catch (UnsupportedInvoiceData|RuntimeException) {
            return false;
        }
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void
    {
        throw new RuntimeException('Számlázz.hu adapter is synchronous.');
    }

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return false;
    }

    public function requestModification(InvoiceData $invoice, InvoiceData $original, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $this->assertIssueableOrReject($invoice);
        throw InvoiceProviderRejected::because('unsupported_invoice_data', null, ['modification_reference_contract']);
    }

    public function requestStorno(InvoiceData $invoice, InvoiceData $original, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $this->assertIssueableOrReject($invoice);
        throw InvoiceProviderRejected::because('unsupported_invoice_data', null, ['storno_reference_contract']);
    }

    public function reconcile(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $number = $invoice->invoiceNumber ?? $invoice->providerInvoiceId;
        $response = $this->client->send('action-szamla_agent_xml', $this->mapper->mapReconcile($number, $operationKey, $this->agentKey($credentials)));
        $this->client->assertSuccessful($response);

        $xml = simplexml_load_string($response->body(), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($xml === false) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'unrecognized_response');
        }

        $xml->registerXPathNamespace('sz', 'http://www.szamlazz.hu/szamla');
        $baseNodes = $xml->xpath('/sz:szamla/sz:alap');
        $base = is_array($baseNodes) ? ($baseNodes[0] ?? null) : null;
        $providerNumber = trim((string) ($base->szamlaszam ?? ''));
        $providerType = trim((string) ($base->tipus ?? ''));
        $providerDate = trim((string) ($base->kelt ?? ''));
        $expectedType = match ($invoice->type) {
            InvoiceType::Normal => 'SZ',
            InvoiceType::Modification => 'HS',
            InvoiceType::Storno => 'SS',
        };

        if ($providerNumber === '' || $providerType === '' || $providerDate === '') {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'provider_not_confirmed');
        }

        if ($providerType !== $expectedType) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, $providerNumber, null, 'document_type_mismatch');
        }

        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $providerDate);
        $dateErrors = \DateTimeImmutable::getLastErrors();

        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $providerDate || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, $providerNumber, null, 'invalid_invoice_date');
        }

        return new InvoiceProviderResult(InvoiceStatus::Issued, $providerNumber, $providerNumber, invoiceDate: CarbonImmutable::instance($parsedDate));
    }

    public function testConnection(InvoiceProviderCredentials $credentials): bool
    {
        if ($credentials->providerCode !== $this->code() || $credentials->secret('agent_key') === null) {
            return false;
        }

        try {
            return $this->client->checkConnection();
        } catch (RuntimeException) {
            return false;
        }
    }

    public function fetchPdf(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?string
    {
        $response = $this->client->send('action-szamla_agent_pdf', $this->mapper->mapPdfQuery($providerInvoiceId, $this->agentKey($credentials)));
        $this->client->assertSuccessful($response);
        $body = $response->body();

        return str_starts_with($body, '%PDF-') ? $body : null;
    }

    private function agentKey(InvoiceProviderCredentials $credentials): string
    {
        if ($credentials->providerCode !== $this->code() || ($key = $credentials->secret('agent_key')) === null || $key === '') {
            throw new RuntimeException('Számlázz.hu credentials are not configured.');
        }

        return $key;
    }

    private function assertIssueableOrReject(InvoiceData $invoice): void
    {
        try {
            $this->mapper->assertIssueable($invoice);
        } catch (UnsupportedInvoiceData $exception) {
            throw InvoiceProviderRejected::because('unsupported_invoice_data', null, [$exception->reason]);
        }
    }
}
