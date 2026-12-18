<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Jobs\SendInvoiceDeliveryMail;
use FountainTrade\Invoicing\Models\DeliveryBlock;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class InvoiceDeliveries
{
    public const string FLAG = 'invoicing.delivery-email';

    public const string MODULE = 'invoicing';

    public const string SEND_PERMISSION = 'invoicing.invoices.send';

    public const string VIEW_PERMISSION = 'invoicing.invoices.view';

    public const string QUOTA_KEY = 'invoice_emails_per_month';

    public const string QUOTA_AUDIT_ACTION = 'invoicing.invoice.delivery_quota_exceeded';

    private const array LOCALES = ['hu', 'en'];

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private MailSuppressions $suppressions,
        private InvoicePdfArchive $archive,
        private AuditLog $audit,
        private RateLimiter $limiter,
        private Repository $config,
        private DatabaseManager $database,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  list<string>  $recipients
     *
     * @throws DeliveryRefused
     * @throws MissingTenantContext
     */
    public function send(Invoice $invoice, array $recipients, ?string $message, ?int $actorId): DeliveryDispatch
    {
        $tenantId = $this->authorizeSending($invoice);

        return $this->queue($invoice, $tenantId, $recipients, $message, $actorId, null);
    }

    /**
     * @throws DeliveryRefused
     * @throws MissingTenantContext
     */
    public function resend(Invoice $invoice, InvoiceDelivery $delivery, ?int $actorId): DeliveryDispatch
    {
        $tenantId = $this->authorizeSending($invoice);

        if ($delivery->tenant_id !== $tenantId || $delivery->invoice_id !== $invoice->id) {
            throw MissingTenantContext::mismatchedTenant(InvoiceDelivery::class, (string) $tenantId, (string) $delivery->tenant_id);
        }

        if ($delivery->status->isInProgress()) {
            throw DeliveryRefused::because('delivery_in_progress');
        }

        if ($delivery->recipient === null || $delivery->recipient_cleared_at !== null) {
            throw DeliveryRefused::because('recipient_cleared');
        }

        return $this->queue($invoice, $tenantId, [$delivery->recipient], $delivery->message, $actorId, $delivery);
    }

    /**
     * @return list<InvoiceDelivery>
     *
     * @throws DeliveryRefused
     * @throws MissingTenantContext
     */
    public function history(Invoice $invoice): array
    {
        $tenantId = $this->tenantId();

        if (Auth::check()) {
            Gate::authorize(self::VIEW_PERMISSION);
        }

        if ($invoice->tenant_id !== $tenantId) {
            throw MissingTenantContext::mismatchedTenant(Invoice::class, (string) $tenantId, (string) $invoice->tenant_id);
        }

        return array_values(InvoiceDelivery::query()
            ->where('tenant_id', $tenantId)
            ->where('invoice_id', $invoice->id)
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->all());
    }

    public function available(): bool
    {
        return $this->features->active(self::FLAG) && $this->entitlements->hasModule(self::MODULE);
    }

    public static function maskAddress(?string $address): ?string
    {
        if ($address === null || ! str_contains($address, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $address, 2);

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    /**
     * @throws DeliveryRefused
     * @throws MissingTenantContext
     */
    private function authorizeSending(Invoice $invoice): int
    {
        $tenantId = $this->tenantId();

        if (Auth::check()) {
            Gate::authorize(self::SEND_PERMISSION);
        }

        if ($invoice->tenant_id !== $tenantId) {
            throw MissingTenantContext::mismatchedTenant(Invoice::class, (string) $tenantId, (string) $invoice->tenant_id);
        }

        return $tenantId;
    }

    /**
     * @throws DeliveryRefused
     * @throws MissingTenantContext
     */
    private function tenantId(): int
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(Invoice::class);
        }

        if (! $this->features->active(self::FLAG)) {
            throw DeliveryRefused::because('feature_disabled');
        }

        if (! $this->entitlements->hasModule(self::MODULE)) {
            throw DeliveryRefused::because('module_not_entitled');
        }

        return (int) $tenantId;
    }

    /**
     * @param  list<string>  $recipients
     *
     * @throws DeliveryRefused
     */
    private function queue(Invoice $invoice, int $tenantId, array $recipients, ?string $message, ?int $actorId, ?InvoiceDelivery $attemptOf): DeliveryDispatch
    {
        if ($invoice->status !== InvoiceStatus::Issued || $invoice->invoice_number === null) {
            throw DeliveryRefused::because('invoice_not_sendable');
        }

        $addresses = $this->addresses($recipients);
        $text = $this->messageText($message);
        $this->assertPdf($invoice);
        $hashes = $this->assertDeliverable($tenantId, $addresses);

        $locale = $this->locale($invoice->language_code);
        $subject = $this->subject($invoice, $tenantId, $locale);
        $now = CarbonImmutable::now();
        $overQuota = $this->exceedsQuota($tenantId, count($addresses), $now);
        $this->reserveRate($tenantId, $invoice->id, count($addresses));

        /** @var list<InvoiceDelivery> $deliveries */
        $deliveries = $this->database->transaction(static function () use ($addresses, $hashes, $invoice, $text, $actorId, $attemptOf, $subject, $locale, $now): array {
            $created = [];

            foreach ($addresses as $index => $address) {
                $created[] = InvoiceDelivery::query()->create([
                    'invoice_id' => $invoice->id,
                    'attempt_of_delivery_id' => $attemptOf?->id,
                    'actor_id' => $actorId,
                    'channel' => 'email',
                    'status' => DeliveryStatus::Queued,
                    'recipient' => $address,
                    'recipient_hash' => $hashes[$index],
                    'message' => $text,
                    'subject' => $subject,
                    'locale' => $locale,
                    'queued_at' => $now,
                ]);
            }

            return $created;
        });

        $this->recordAudit($tenantId, $actorId, 'invoicing.invoice.send_requested', $invoice->id, [
            'delivery_ids' => array_map(static fn (InvoiceDelivery $delivery): int => $delivery->id, $deliveries),
            'recipient_hashes' => $hashes,
            'resend' => $attemptOf !== null,
        ], $now);

        if ($overQuota) {
            $this->recordAudit($tenantId, $actorId, self::QUOTA_AUDIT_ACTION, $invoice->id, [
                'limit' => $this->entitlements->limit(self::QUOTA_KEY),
            ], $now);
        }

        foreach ($deliveries as $delivery) {
            try {
                SendInvoiceDeliveryMail::dispatch($tenantId, $delivery->id)->afterCommit();
            } catch (Throwable $exception) {
                $this->logger->error('invoicing.delivery_dispatch_failed', [
                    'tenant_id' => $tenantId,
                    'delivery_id' => $delivery->id,
                    'error' => $exception::class,
                ]);
            }
        }

        return new DeliveryDispatch($deliveries, $overQuota);
    }

    /**
     * @param  list<string>  $recipients
     * @return list<string>
     *
     * @throws DeliveryRefused
     */
    private function addresses(array $recipients): array
    {
        $unique = [];

        foreach ($recipients as $recipient) {
            $address = trim($recipient);

            if ($address === '' || strlen($address) > 254 || preg_match('/[\x00-\x1f\x7f\s,;<>]/', $address) === 1 || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw DeliveryRefused::because('invalid_recipient');
            }

            $unique[mb_strtolower($address)] = $address;
        }

        if ($unique === []) {
            throw DeliveryRefused::because('no_recipients');
        }

        if (count($unique) > (int) $this->config->get('invoicing.delivery.max_recipients', 3)) {
            throw DeliveryRefused::because('too_many_recipients');
        }

        return array_values($unique);
    }

    /**
     * @throws DeliveryRefused
     */
    private function messageText(?string $message): ?string
    {
        if ($message === null) {
            return null;
        }

        $text = trim(str_replace("\r\n", "\n", $message));

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > (int) $this->config->get('invoicing.delivery.max_message_characters', 1000)) {
            throw DeliveryRefused::because('message_too_long');
        }

        if (preg_match('/[<>]|[\x00-\x09\x0b-\x1f\x7f]|(?:https?|ftp|mailto|javascript|data):|:\/\/|www\.|@/i', $text) === 1) {
            throw DeliveryRefused::because('message_invalid');
        }

        return $text;
    }

    /**
     * @throws DeliveryRefused
     */
    private function assertPdf(Invoice $invoice): void
    {
        $contents = $this->archive->contents($invoice);

        if ($contents === null) {
            throw DeliveryRefused::because('pdf_missing');
        }

        if (strlen($contents) > (int) $this->config->get('invoicing.delivery.max_pdf_bytes', 10485760)) {
            throw DeliveryRefused::because('pdf_too_large');
        }
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     *
     * @throws DeliveryRefused
     */
    private function assertDeliverable(int $tenantId, array $addresses): array
    {
        $hashes = array_map(fn (string $address): string => $this->suppressions->addressHash($address), $addresses);

        if (DeliveryBlock::query()->where('tenant_id', $tenantId)->whereIn('recipient_hash', $hashes)->exists()) {
            throw DeliveryRefused::because('recipient_blocked');
        }

        foreach ($addresses as $address) {
            if ($this->suppressions->isSuppressed($address)) {
                throw DeliveryRefused::because('recipient_suppressed');
            }
        }

        return $hashes;
    }

    /**
     * @throws DeliveryRefused
     */
    private function reserveRate(int $tenantId, int $invoiceId, int $count): void
    {
        $limits = [
            'invoicing-delivery:invoice:'.$tenantId.':'.$invoiceId => (int) $this->config->get('invoicing.delivery.per_invoice_per_hour', 6),
            'invoicing-delivery:tenant:'.$tenantId => (int) $this->config->get('invoicing.delivery.per_tenant_per_hour', 120),
        ];
        $reserved = [];

        foreach ($limits as $key => $maximum) {
            $total = $this->limiter->increment($key, 3600, $count);
            $reserved[] = $key;

            if ($total > $maximum) {
                foreach ($reserved as $reservedKey) {
                    $this->limiter->decrement($reservedKey, 3600, $count);
                }

                throw DeliveryRefused::because('rate_limited');
            }
        }
    }

    private function exceedsQuota(int $tenantId, int $adding, CarbonImmutable $now): bool
    {
        $limit = $this->entitlements->limit(self::QUOTA_KEY);

        if ($limit === null) {
            return false;
        }

        $used = InvoiceDelivery::query()
            ->where('tenant_id', $tenantId)
            ->where('queued_at', '>=', $now->startOfMonth())
            ->count();

        return $used + $adding > $limit;
    }

    private function locale(?string $language): string
    {
        return $language !== null && in_array($language, self::LOCALES, true) ? $language : 'hu';
    }

    private function subject(Invoice $invoice, int $tenantId, string $locale): string
    {
        $name = $this->tenants->find($tenantId)?->summary->name ?? '';

        return mb_substr(__('invoicing::delivery.mail.subject', [
            'number' => self::singleLine((string) $invoice->invoice_number),
            'issuer' => self::singleLine($name),
        ], $locale), 0, 190);
    }

    public static function singleLine(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function recordAudit(int $tenantId, ?int $actorId, string $action, int $invoiceId, array $context, CarbonImmutable $at): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'invoicing_invoice',
            subjectId: $invoiceId,
            context: $context,
            occurredAt: $at,
        ));
    }
}
