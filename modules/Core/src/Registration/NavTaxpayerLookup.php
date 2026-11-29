<?php

declare(strict_types=1);

namespace FountainTrade\Core\Registration;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use FountainTrade\Core\Contracts\Tenancy\CompanyType;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerData;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookup;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookupResult;
use FountainTrade\Core\Contracts\Tenancy\VatStatus;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class NavTaxpayerLookup implements TaxpayerLookup
{
    private const string API_NS = 'http://schemas.nav.gov.hu/OSA/3.0/api';

    private const string COMMON_NS = 'http://schemas.nav.gov.hu/NTCA/1.0/common';

    public function __construct(
        private HttpFactory $http,
        private ConfigRepository $config,
    ) {}

    public function lookup(string $taxNumber): TaxpayerLookupResult
    {
        $credentials = $this->credentials();

        if ($credentials === null) {
            return TaxpayerLookupResult::notConfigured(__('core::registration.nav_lookup.not_configured'));
        }

        $taxpayerId = $this->extractTaxpayerId($taxNumber);

        if ($taxpayerId === null) {
            return TaxpayerLookupResult::notFound(__('core::registration.nav_lookup.not_found'));
        }

        try {
            $requestXml = $this->buildRequestXml($credentials, $taxpayerId);
            $response = $this->http
                ->withBody($requestXml, 'application/xml')
                ->accept('application/xml')
                ->connectTimeout(min(3, $credentials['timeout']))
                ->timeout($credentials['timeout'])
                ->post(rtrim($credentials['base_url'], '/').'/queryTaxpayer');
        } catch (Throwable) {
            Log::warning('NAV taxpayer lookup connection failed.');

            return TaxpayerLookupResult::unavailable(__('core::registration.nav_lookup.unavailable'));
        }

        if ($response->failed()) {
            Log::warning('NAV taxpayer lookup returned HTTP error.', ['status' => $response->status()]);

            return TaxpayerLookupResult::unavailable(__('core::registration.nav_lookup.unavailable'));
        }

        return $this->parseResponse($response->body(), $taxpayerId);
    }

    /**
     * @return array{
     *     base_url: string,
     *     login: string,
     *     password: string,
     *     signing_key: string,
     *     tax_number: string,
     *     timeout: int,
     *     software: array{
     *         id: string,
     *         name: string,
     *         operation: string,
     *         main_version: string,
     *         dev_name: string,
     *         dev_contact: string
     *     }
     * }|null
     */
    private function credentials(): ?array
    {
        $raw = $this->config->get('services.nav');

        if (! is_array($raw)) {
            return null;
        }

        $baseUrl = $this->nonEmptyString($raw['base_url'] ?? null);
        $login = $this->nonEmptyString($raw['login'] ?? null);
        $password = $this->nonEmptyString($raw['password'] ?? null);
        $signingKey = $this->nonEmptyString($raw['signing_key'] ?? null);
        $taxNumber = $this->extractTaxpayerId((string) ($raw['tax_number'] ?? ''));

        if ($baseUrl === null || $login === null || $password === null || $signingKey === null || $taxNumber === null) {
            return null;
        }

        $software = is_array($raw['software'] ?? null) ? $raw['software'] : [];
        $timeout = is_numeric($raw['timeout'] ?? null) ? max(1, (int) $raw['timeout']) : 5;

        return [
            'base_url' => $baseUrl,
            'login' => $login,
            'password' => $password,
            'signing_key' => $signingKey,
            'tax_number' => $taxNumber,
            'timeout' => $timeout,
            'software' => [
                'id' => $this->nonEmptyString($software['id'] ?? null) ?? 'FOUNTAINTRADE-2000',
                'name' => $this->nonEmptyString($software['name'] ?? null) ?? 'FountainTrade',
                'operation' => $this->nonEmptyString($software['operation'] ?? null) ?? 'ONLINE_SERVICE',
                'main_version' => $this->nonEmptyString($software['main_version'] ?? null) ?? '2.0',
                'dev_name' => $this->nonEmptyString($software['dev_name'] ?? null) ?? 'FountainTrade',
                'dev_contact' => $this->nonEmptyString($software['dev_contact'] ?? null) ?? 'support@fountaintrade.hu',
            ],
        ];
    }

    /**
     * @param  array{
     *     base_url: string,
     *     login: string,
     *     password: string,
     *     signing_key: string,
     *     tax_number: string,
     *     timeout: int,
     *     software: array{
     *         id: string,
     *         name: string,
     *         operation: string,
     *         main_version: string,
     *         dev_name: string,
     *         dev_contact: string
     *     }
     * }  $credentials
     */
    private function buildRequestXml(array $credentials, string $taxpayerId): string
    {
        $now = CarbonImmutable::now('UTC');
        $requestId = 'FT'.$now->format('YmdHis').bin2hex(random_bytes(5));
        $timestamp = $now->format('Y-m-d\TH:i:s.000\Z');
        $signatureTimestamp = $now->format('YmdHis');
        $passwordHash = strtoupper(hash('sha512', $credentials['password']));
        $requestSignature = strtoupper(hash('sha3-512', $requestId.$signatureTimestamp.$credentials['signing_key']));

        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS(self::API_NS, 'QueryTaxpayerRequest');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:common', self::COMMON_NS);
        $document->appendChild($root);

        $header = $document->createElementNS(self::COMMON_NS, 'common:header');
        $this->appendTextElement($document, $header, self::COMMON_NS, 'common:requestId', $requestId);
        $this->appendTextElement($document, $header, self::COMMON_NS, 'common:timestamp', $timestamp);
        $this->appendTextElement($document, $header, self::COMMON_NS, 'common:requestVersion', '3.0');
        $this->appendTextElement($document, $header, self::COMMON_NS, 'common:headerVersion', '1.0');
        $root->appendChild($header);

        $user = $document->createElementNS(self::COMMON_NS, 'common:user');
        $this->appendTextElement($document, $user, self::COMMON_NS, 'common:login', $credentials['login']);
        $passwordNode = $this->appendTextElement($document, $user, self::COMMON_NS, 'common:passwordHash', $passwordHash);
        $passwordNode->setAttribute('cryptoType', 'SHA-512');
        $this->appendTextElement($document, $user, self::COMMON_NS, 'common:taxNumber', $credentials['tax_number']);
        $signatureNode = $this->appendTextElement($document, $user, self::COMMON_NS, 'common:requestSignature', $requestSignature);
        $signatureNode->setAttribute('cryptoType', 'SHA3-512');
        $root->appendChild($user);

        $software = $document->createElementNS(self::API_NS, 'software');
        $this->appendTextElement($document, $software, self::API_NS, 'softwareId', $credentials['software']['id']);
        $this->appendTextElement($document, $software, self::API_NS, 'softwareName', $credentials['software']['name']);
        $this->appendTextElement($document, $software, self::API_NS, 'softwareOperation', $credentials['software']['operation']);
        $this->appendTextElement($document, $software, self::API_NS, 'softwareMainVersion', $credentials['software']['main_version']);
        $this->appendTextElement($document, $software, self::API_NS, 'softwareDevName', $credentials['software']['dev_name']);
        $this->appendTextElement($document, $software, self::API_NS, 'softwareDevContact', $credentials['software']['dev_contact']);
        $root->appendChild($software);

        $this->appendTextElement($document, $root, self::API_NS, 'taxNumber', $taxpayerId);

        return (string) $document->saveXML();
    }

    private function parseResponse(string $body, string $requestedTaxpayerId): TaxpayerLookupResult
    {
        if (trim($body) === '') {
            return TaxpayerLookupResult::unavailable(__('core::registration.nav_lookup.unavailable'));
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $loaded = $document->loadXML($body, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $loaded) {
            Log::warning('NAV taxpayer lookup returned invalid XML.');

            return TaxpayerLookupResult::unavailable(__('core::registration.nav_lookup.unavailable'));
        }

        $xpath = new DOMXPath($document);

        $funcCode = $this->firstText($xpath, '//*[local-name()="result"]/*[local-name()="funcCode"]');

        if ($funcCode !== 'OK') {
            $errorCode = $this->firstText($xpath, '//*[local-name()="result"]/*[local-name()="errorCode"]');
            Log::warning('NAV taxpayer lookup returned error response.', ['error_code' => $errorCode]);

            return TaxpayerLookupResult::unavailable(__('core::registration.nav_lookup.unavailable'));
        }

        $validity = strtolower($this->firstText($xpath, '//*[local-name()="taxpayerValidity"]') ?? '');

        if ($validity !== 'true') {
            return TaxpayerLookupResult::notFound(__('core::registration.nav_lookup.not_found'));
        }

        $legalName = $this->firstText($xpath, '//*[local-name()="taxpayerData"]/*[local-name()="taxpayerName"]');

        if ($legalName === null) {
            return TaxpayerLookupResult::notFound(__('core::registration.nav_lookup.not_found'));
        }

        $taxpayerId = $this->firstText($xpath, '//*[local-name()="taxNumberDetail"]/*[local-name()="taxpayerId"]') ?? $requestedTaxpayerId;
        $vatCode = $this->firstText($xpath, '//*[local-name()="taxNumberDetail"]/*[local-name()="vatCode"]');
        $countyCode = $this->firstText($xpath, '//*[local-name()="taxNumberDetail"]/*[local-name()="countyCode"]');
        $fullTaxNumber = ($vatCode !== null && $countyCode !== null)
            ? sprintf('%s-%s-%s', $taxpayerId, $vatCode, $countyCode)
            : $taxpayerId;

        $addressItem = $this->selectAddressItem($xpath);

        return TaxpayerLookupResult::found(
            taxpayer: new TaxpayerData(
                taxNumber: $fullTaxNumber,
                legalName: $legalName,
                shortName: $this->firstText($xpath, '//*[local-name()="taxpayerData"]/*[local-name()="taxpayerShortName"]'),
                companyType: $this->mapCompanyType($this->firstText($xpath, '//*[local-name()="taxpayerData"]/*[local-name()="incorporation"]')),
                vatStatus: $this->mapVatStatus($vatCode),
                groupTaxNumber: $this->firstText($xpath, '//*[local-name()="vatGroupMembership"]/*[local-name()="vatGroupMemberTaxNumber"]'),
                headquartersCountry: strtoupper($this->firstText($xpath, './/*[local-name()="countryCode"]', $addressItem) ?? 'HU'),
                headquartersPostalCode: $this->firstText($xpath, './/*[local-name()="postalCode"]', $addressItem),
                headquartersCity: $this->firstText($xpath, './/*[local-name()="city"]', $addressItem),
                headquartersStreetName: $this->firstText($xpath, './/*[local-name()="streetName"]', $addressItem),
                headquartersStreetType: $this->firstText($xpath, './/*[local-name()="publicPlaceCategory"]', $addressItem),
                headquartersHouseNumber: $this->formatHouseNumber($xpath, $addressItem),
            ),
            message: __('core::registration.nav_lookup.found'),
        );
    }

    private function selectAddressItem(DOMXPath $xpath): ?DOMNode
    {
        $items = $xpath->query('//*[local-name()="taxpayerAddressList"]/*[local-name()="taxpayerAddressItem"]');

        if (! $items instanceof DOMNodeList || $items->length === 0) {
            return null;
        }

        foreach ($items as $item) {
            if (! $item instanceof DOMNode) {
                continue;
            }

            $type = strtoupper($this->firstText($xpath, './*[local-name()="taxpayerAddressType"]', $item) ?? '');

            if ($type === 'HQ') {
                return $item;
            }
        }

        $first = $items->item(0);

        return $first instanceof DOMNode ? $first : null;
    }

    private function formatHouseNumber(DOMXPath $xpath, ?DOMNode $addressItem): ?string
    {
        if ($addressItem === null) {
            return null;
        }

        $parts = array_filter([
            $this->firstText($xpath, './/*[local-name()="number"]', $addressItem),
            $this->firstText($xpath, './/*[local-name()="building"]', $addressItem),
            $this->firstText($xpath, './/*[local-name()="staircase"]', $addressItem),
            $this->firstText($xpath, './/*[local-name()="floor"]', $addressItem),
            $this->firstText($xpath, './/*[local-name()="door"]', $addressItem),
        ], static fn (?string $part): bool => $part !== null);

        return $parts === [] ? null : implode(' ', $parts);
    }

    private function mapCompanyType(?string $incorporation): ?CompanyType
    {
        return match (strtoupper((string) $incorporation)) {
            'ORGANIZATION' => CompanyType::Company,
            'SELF_EMPLOYED' => CompanyType::SoleProprietor,
            'TAXABLE_PERSON' => CompanyType::Other,
            default => null,
        };
    }

    private function mapVatStatus(?string $vatCode): ?VatStatus
    {
        return match ($vatCode) {
            '1' => VatStatus::VatExempt,
            '2', '4', '5' => VatStatus::General,
            default => null,
        };
    }

    private function extractTaxpayerId(string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', $input);

        if (! is_string($digits) || strlen($digits) < 8) {
            return null;
        }

        return substr($digits, 0, 8);
    }

    private function nonEmptyString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function firstText(DOMXPath $xpath, string $query, ?DOMNode $context = null): ?string
    {
        $nodes = $xpath->query($query, $context);

        if (! $nodes instanceof DOMNodeList || $nodes->length === 0) {
            return null;
        }

        $node = $nodes->item(0);

        if (! $node instanceof DOMNode) {
            return null;
        }

        $value = trim($node->textContent);

        return $value === '' ? null : $value;
    }

    private function appendTextElement(
        DOMDocument $document,
        DOMElement $parent,
        string $namespace,
        string $qualifiedName,
        string $value,
    ): DOMElement {
        $element = $document->createElementNS($namespace, $qualifiedName);
        $element->appendChild($document->createTextNode($value));
        $parent->appendChild($element);

        return $element;
    }
}
