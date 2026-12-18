<?php

declare(strict_types=1);

$integer = static fn (string $key, int $default): int => (int) env($key, $default);

return [

    'worker_timeout' => $integer('QUEUE_WORKER_TIMEOUT', 60),

    'jobs' => [
        \App\Database\Backfill\Backfill::class,
        \App\Mail\Resend\SendResendMessage::class,
        \FountainTrade\Billing\Jobs\ProcessBillingWebhookEvent::class,
        \FountainTrade\Billing\Jobs\RequestPlatformInvoice::class,
        \FountainTrade\Channels\Jobs\DispatchOutbound::class,
        \FountainTrade\Channels\Jobs\PollOrders::class,
        \FountainTrade\Channels\Jobs\ProcessInboundEvent::class,
        \FountainTrade\Channels\Jobs\ProcessLinkWizardPage::class,
        \FountainTrade\Channels\Jobs\PublishProducts::class,
        \FountainTrade\Channels\Jobs\ReconcileConnection::class,
        \FountainTrade\Core\Jobs\BuildTenantExport::class,
        \FountainTrade\Import\Jobs\ProcessImportRun::class,
        \FountainTrade\InvoicingHu\Jobs\SyncIncomingInvoices::class,
        \FountainTrade\InvoicingOwn\Jobs\GenerateOwnExport::class,
        \FountainTrade\InvoicingOwn\Jobs\ProcessTaxReport::class,
        \FountainTrade\Invoicing\Jobs\ArchiveInvoicePdf::class,
        \FountainTrade\Invoicing\Jobs\SendInvoiceDeliveryMail::class,
        \FountainTrade\Pos\Receipts\ReceiptMail::class,
        \FountainTrade\ReceiptData\Jobs\SubmitReceiptData::class,
    ],

    'names' => ['critical', 'default', 'invoicing', 'channels', 'feeds', 'ai', 'mail'],

    'tenant_fairness' => [
        'slot_ttl' => $integer('QUEUE_FAIRNESS_SLOT_TTL', 900),
        'release_delay' => $integer('QUEUE_FAIRNESS_RELEASE_DELAY', 15),
        'default' => [
            'concurrency' => $integer('QUEUE_FAIRNESS_CONCURRENCY', 2),
            'per_minute' => $integer('QUEUE_FAIRNESS_PER_MINUTE', 120),
        ],
        'queues' => [
            'invoicing' => ['concurrency' => $integer('QUEUE_FAIRNESS_INVOICING_CONCURRENCY', 2), 'per_minute' => $integer('QUEUE_FAIRNESS_INVOICING_PER_MINUTE', 120)],
            'channels' => ['concurrency' => $integer('QUEUE_FAIRNESS_CHANNELS_CONCURRENCY', 1), 'per_minute' => $integer('QUEUE_FAIRNESS_CHANNELS_PER_MINUTE', 60)],
            'feeds' => ['concurrency' => $integer('QUEUE_FAIRNESS_FEEDS_CONCURRENCY', 1), 'per_minute' => $integer('QUEUE_FAIRNESS_FEEDS_PER_MINUTE', 30)],
            'ai' => ['concurrency' => $integer('QUEUE_FAIRNESS_AI_CONCURRENCY', 1), 'per_minute' => $integer('QUEUE_FAIRNESS_AI_PER_MINUTE', 30)],
            'mail' => ['concurrency' => $integer('QUEUE_FAIRNESS_MAIL_CONCURRENCY', 2), 'per_minute' => $integer('QUEUE_FAIRNESS_MAIL_PER_MINUTE', 120)],
        ],
    ],

];
