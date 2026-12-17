<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Invoicing\Delivery\DeliveryDispatch;
use FountainTrade\Invoicing\Delivery\DeliveryRefused;
use FountainTrade\Invoicing\Delivery\InvoiceDeliveries;
use FountainTrade\Invoicing\Http\Requests\SendInvoiceDeliveryRequest;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class InvoiceDeliveryController
{
    public function __construct(private readonly InvoiceDeliveries $deliveries) {}

    public function index(Invoice $invoice): JsonResponse
    {
        try {
            $history = $this->deliveries->history($invoice);
        } catch (DeliveryRefused $refused) {
            $this->abortFor($refused->reason);
        } catch (MissingTenantContext) {
            abort(404);
        }

        return response()->json(['deliveries' => array_map($this->present(...), $history)]);
    }

    public function store(SendInvoiceDeliveryRequest $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validated();
        $message = $validated['message'] ?? null;

        try {
            $dispatch = $this->deliveries->send(
                $invoice,
                array_values(array_map(strval(...), $validated['recipients'])),
                is_string($message) ? $message : null,
                $this->actorId($request),
            );
        } catch (DeliveryRefused $refused) {
            $this->abortFor($refused->reason);
        } catch (MissingTenantContext) {
            abort(404);
        }

        return $this->accepted($dispatch);
    }

    public function resend(Request $request, Invoice $invoice, InvoiceDelivery $delivery): JsonResponse
    {
        abort_unless($delivery->invoice_id === $invoice->id, 404);

        try {
            $dispatch = $this->deliveries->resend($invoice, $delivery, $this->actorId($request));
        } catch (DeliveryRefused $refused) {
            $this->abortFor($refused->reason);
        } catch (MissingTenantContext) {
            abort(404);
        }

        return $this->accepted($dispatch);
    }

    private function accepted(DeliveryDispatch $dispatch): JsonResponse
    {
        return response()->json([
            'message' => __('invoicing::delivery.sent'),
            'over_quota' => $dispatch->overQuota,
            'quota_warning' => $dispatch->overQuota ? __('invoicing::delivery.quota_warning') : null,
            'deliveries' => array_map($this->present(...), $dispatch->deliveries),
        ], 202);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(InvoiceDelivery $delivery): array
    {
        return [
            'id' => $delivery->id,
            'invoice_id' => $delivery->invoice_id,
            'attempt_of_delivery_id' => $delivery->attempt_of_delivery_id,
            'status' => $delivery->status->value,
            'status_label' => $this->statusLabel($delivery),
            'tracking' => $delivery->tracking,
            'recipient' => InvoiceDeliveries::maskAddress($delivery->recipient),
            'recipient_cleared' => $delivery->recipient_cleared_at !== null,
            'subject' => $delivery->subject,
            'failure_code' => $delivery->failure_code,
            'queued_at' => $delivery->queued_at->toIso8601String(),
            'sent_at' => $delivery->sent_at?->toIso8601String(),
            'delivered_at' => $delivery->delivered_at?->toIso8601String(),
            'failed_at' => $delivery->failed_at?->toIso8601String(),
        ];
    }

    private function statusLabel(InvoiceDelivery $delivery): string
    {
        return match ($delivery->status->value) {
            'queued' => __('invoicing::delivery.statuses.queued'),
            'sending' => __('invoicing::delivery.statuses.sending'),
            'sent' => __('invoicing::delivery.statuses.sent'),
            'delayed' => __('invoicing::delivery.statuses.delayed'),
            'delivered' => __('invoicing::delivery.statuses.delivered'),
            'failed' => __('invoicing::delivery.statuses.failed'),
            'suppressed' => __('invoicing::delivery.statuses.suppressed'),
            'bounced' => __('invoicing::delivery.statuses.bounced'),
            default => __('invoicing::delivery.statuses.complained'),
        };
    }

    private function abortFor(string $reason): never
    {
        abort_if($reason === 'feature_disabled', 404);
        abort_if($reason === 'module_not_entitled', 403);

        $message = $this->errorMessage($reason);

        abort_if($reason === 'rate_limited', response()->json(['message' => $message], 429));

        throw ValidationException::withMessages([$this->errorField($reason) => $message]);
    }

    private function errorField(string $reason): string
    {
        return match ($reason) {
            'no_recipients', 'too_many_recipients', 'invalid_recipient', 'recipient_blocked', 'recipient_suppressed' => 'recipients',
            'message_too_long', 'message_invalid' => 'message',
            default => 'delivery',
        };
    }

    private function errorMessage(string $reason): string
    {
        return match ($reason) {
            'invoice_not_sendable' => __('invoicing::delivery.errors.invoice_not_sendable'),
            'pdf_missing' => __('invoicing::delivery.errors.pdf_missing'),
            'pdf_too_large' => __('invoicing::delivery.errors.pdf_too_large'),
            'no_recipients' => __('invoicing::delivery.errors.no_recipients'),
            'too_many_recipients' => __('invoicing::delivery.errors.too_many_recipients'),
            'invalid_recipient' => __('invoicing::delivery.errors.invalid_recipient'),
            'message_too_long' => __('invoicing::delivery.errors.message_too_long'),
            'message_invalid' => __('invoicing::delivery.errors.message_invalid'),
            'recipient_blocked' => __('invoicing::delivery.errors.recipient_blocked'),
            'recipient_suppressed' => __('invoicing::delivery.errors.recipient_suppressed'),
            'rate_limited' => __('invoicing::delivery.errors.rate_limited'),
            'delivery_in_progress' => __('invoicing::delivery.errors.delivery_in_progress'),
            default => __('invoicing::delivery.errors.recipient_cleared'),
        };
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
