<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi\Http\Controllers;

use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\PrivateApi\ApiOutcome;
use FountainTrade\Invoicing\PrivateApi\InvoiceInputInvalid;
use FountainTrade\Invoicing\PrivateApi\InvoiceInputValidator;
use FountainTrade\Invoicing\PrivateApi\PrivateApiInvoices;
use FountainTrade\Invoicing\PrivateApi\PrivateApiPrincipal;
use FountainTrade\Invoicing\PrivateApi\PrivateApiResponder;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class PrivateApiController
{
    private const string IDEMPOTENCY_PATTERN = '/^[A-Za-z0-9._:-]{16,128}$/';

    public function __construct(
        private PrivateApiInvoices $invoices,
        private InvoiceInputValidator $validator,
        private InvoiceProviderSettingsDirectory $providerSettings,
        private ConfigRepository $config,
    ) {}

    public function self(Request $request): JsonResponse
    {
        $principal = $this->principal($request);
        $canIssue = $principal->can(PrivateApiScope::InvoicesIssue)
            && $principal->mode === PrivateApiMode::Live
            && ($this->providerSettings->currentProviderCode() !== null
                || ($this->config->get('invoicing.development_issuer.enabled', false) && app()->environment(['local', 'testing'])));

        return $this->respond($request, 200, ['data' => [
            'key_id' => $principal->keyId,
            'client_key' => $principal->clientKey,
            'scopes' => $principal->scopes,
            'expires_at' => $principal->tokenExpiresAt->toIso8601String(),
            'currency' => $principal->currency,
            'mode' => $principal->mode->value,
            'can_issue' => $canIssue,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $principal = $this->principal($request);

        if (! $principal->can(PrivateApiScope::InvoicesCreate)) {
            return $this->insufficientScope($request);
        }

        $key = $this->idempotencyKey($request);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        $body = $this->body($request);

        if ($body instanceof JsonResponse) {
            return $body;
        }

        if (($body['issue'] ?? false) === true && ! $principal->can(PrivateApiScope::InvoicesIssue)) {
            return $this->insufficientScope($request);
        }

        try {
            $input = $this->validator->validate($body);
        } catch (InvoiceInputInvalid $invalid) {
            return PrivateApiResponder::error($request, 422, $invalid->errorCode, 'The request body is not valid.', $invalid->details);
        }

        return PrivateApiResponder::respond($request, $this->invoices->create($principal, $input, $key));
    }

    public function show(Request $request, string $invoice): JsonResponse
    {
        $principal = $this->principal($request);

        if (! $principal->can(PrivateApiScope::InvoicesRead)) {
            return $this->insufficientScope($request);
        }

        return PrivateApiResponder::respond($request, $this->invoices->show($principal, (int) $invoice));
    }

    public function pdf(Request $request, string $invoice): Response
    {
        $principal = $this->principal($request);

        if (! $principal->can(PrivateApiScope::InvoicesRead)) {
            return $this->insufficientScope($request);
        }

        $result = $this->invoices->pdf($principal, (int) $invoice);

        if ($result instanceof ApiOutcome) {
            return PrivateApiResponder::respond($request, $result);
        }

        $request->attributes->set(PrivateApiResponder::INVOICE_ID, (int) $invoice);

        return new Response($result, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="invoice-%d.pdf"', (int) $invoice),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $principal = $this->principal($request);

        if (! $principal->can(PrivateApiScope::InvoicesRead)) {
            return $this->insufficientScope($request);
        }

        $reference = $request->query('external_reference');

        if (! is_string($reference) || preg_match('/^[A-Za-z0-9._:-]{1,80}$/', $reference) !== 1) {
            return PrivateApiResponder::error($request, 422, 'validation_failed', 'The request is not valid.', ['external_reference' => 'required']);
        }

        return PrivateApiResponder::respond($request, $this->invoices->findByReference($principal, $reference));
    }

    public function issue(Request $request, string $invoice): JsonResponse
    {
        $principal = $this->principal($request);

        if (! $principal->can(PrivateApiScope::InvoicesIssue)) {
            return $this->insufficientScope($request);
        }

        $key = $this->idempotencyKey($request);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        return PrivateApiResponder::respond($request, $this->invoices->issue($principal, (int) $invoice, $key));
    }

    public function fallback(Request $request): JsonResponse
    {
        return PrivateApiResponder::error($request, 404, 'not_found', 'The resource was not found.');
    }

    private function principal(Request $request): PrivateApiPrincipal
    {
        $principal = $request->attributes->get(PrivateApiResponder::PRINCIPAL);

        assert($principal instanceof PrivateApiPrincipal);

        return $principal;
    }

    private function idempotencyKey(Request $request): string|JsonResponse
    {
        $key = $request->headers->get('Idempotency-Key');

        if ($key === null || preg_match(self::IDEMPOTENCY_PATTERN, $key) !== 1) {
            return PrivateApiResponder::error($request, 400, 'idempotency_key_required', 'A valid Idempotency-Key header is required.');
        }

        return $key;
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    private function body(Request $request): array|JsonResponse
    {
        $content = $request->getContent();

        if (strlen($content) > (int) $this->config->get('invoicing.private_api.max_body_bytes', 262144)) {
            return PrivateApiResponder::error($request, 413, 'payload_too_large', 'The request body is too large.');
        }

        $decoded = json_decode($content, true);

        if (! is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            return PrivateApiResponder::error($request, 400, 'malformed_request', 'The request body must be a JSON object.');
        }

        return $decoded;
    }

    private function insufficientScope(Request $request): JsonResponse
    {
        return PrivateApiResponder::error($request, 403, 'insufficient_scope', 'The token has no scope for this operation.');
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function respond(Request $request, int $status, array $body): JsonResponse
    {
        return new JsonResponse($body, $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
