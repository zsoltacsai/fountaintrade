<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http;

use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class ChannelsErrorRenderer
{
    private const array NOT_FOUND = ['connection_not_found', 'feature_disabled', 'run_not_found', 'link_not_found', 'candidate_not_found', 'order_not_found', 'item_not_found'];

    private const array FORBIDDEN = ['module_not_entitled'];

    private const array MESSAGES = [
        'blocked_address' => 'channels::channels.errors.blocked_address',
        'connection_changed' => 'channels::channels.errors.connection_changed',
        'invalid_credentials' => 'channels::channels.errors.invalid_credentials',
        'pairing_link_unsupported' => 'channels::channels.errors.pairing_link_unsupported',
        'callback_not_https' => 'channels::channels.errors.callback_not_https',
        'invalid_name' => 'channels::channels.errors.invalid_name',
        'invalid_reason' => 'channels::channels.errors.invalid_reason',
        'currency_mismatch' => 'channels::channels.errors.currency_mismatch',
        'invalid_settings' => 'channels::channels.errors.invalid_settings',
        'invalid_location' => 'channels::channels.errors.invalid_location',
        'locations_required' => 'channels::channels.errors.locations_required',
        'invalid_transition' => 'channels::channels.errors.invalid_transition',
        'limit_exceeded' => 'channels::channels.errors.limit_exceeded',
        'store_rate_limited' => 'channels::channels.errors.store_rate_limited',
        'store_unauthorized' => 'channels::channels.errors.store_unauthorized',
        'store_unreachable' => 'channels::channels.errors.store_unreachable',
        'tls_error' => 'channels::channels.errors.tls_error',
        'unknown_connector' => 'channels::channels.errors.unknown_connector',
        'unsupported_version' => 'channels::channels.errors.unsupported_version',
        'wizard_running' => 'channels::channels.errors.wizard_running',
        'run_not_ready' => 'channels::channels.errors.run_not_ready',
        'product_not_found' => 'channels::channels.errors.product_not_found',
        'link_conflict' => 'channels::channels.errors.link_conflict',
        'invalid_selection' => 'channels::channels.errors.invalid_selection',
        'invalid_product_selection' => 'channels::channels.errors.invalid_product_selection',
        'invalid_scope' => 'channels::channels.errors.invalid_scope',
        'invalid_category' => 'channels::channels.errors.invalid_category',
        'invalid_action' => 'channels::channels.errors.invalid_action',
        'selection_limit_reached' => 'channels::channels.errors.selection_limit_reached',
        'sku_too_long' => 'channels::channels.errors.sku_too_long',
        'invalid_filter' => 'channels::channels.errors.invalid_filter',
        'verification_required' => 'channels::channels.errors.verification_required',
        'webhooks_not_registered' => 'channels::channels.errors.webhooks_not_registered',
        'rotation_in_progress' => 'channels::channels.errors.rotation_in_progress',
        'webhook_rotation_failed' => 'channels::channels.errors.webhook_rotation_failed',
        'order_not_approvable' => 'channels::channels.errors.order_not_approvable',
        'order_not_rejectable' => 'channels::channels.errors.order_not_rejectable',
        'operation_key_conflict' => 'channels::channels.errors.operation_key_conflict',
        'invalid_operation_key' => 'channels::channels.errors.invalid_operation_key',
        'fulfilment_location_missing' => 'channels::channels.errors.fulfilment_location_missing',
        'reject_reason_required' => 'channels::channels.errors.reject_reason_required',
        'invalid_batch' => 'channels::channels.errors.invalid_batch',
        'reconcile_not_halted' => 'channels::channels.errors.reconcile_not_halted',
        'publish_unsupported' => 'channels::channels.errors.publish_unsupported',
        'customers_unavailable' => 'channels::channels.errors.customers_unavailable',
        'customer_rejected' => 'channels::channels.errors.customer_rejected',
        'order_not_documentable' => 'channels::channels.errors.order_not_documentable',
        'buyer_incomplete' => 'channels::channels.errors.buyer_incomplete',
        'draft_rejected' => 'channels::channels.errors.draft_rejected',
        'draft_totals_mismatch' => 'channels::channels.errors.draft_totals_mismatch',
        'invoicing_unavailable' => 'channels::channels.errors.invoicing_unavailable',
    ];

    public function __construct(private ExceptionHandler $handler) {}

    public function render(InvalidChannelOperation $exception, Request $request): Response
    {
        if (in_array($exception->reason, self::NOT_FOUND, true)) {
            return $this->handler->render($request, new NotFoundHttpException);
        }

        if (in_array($exception->reason, self::FORBIDDEN, true)) {
            return $this->handler->render($request, new AccessDeniedHttpException);
        }

        $message = $this->message($exception->reason);

        if ($request->expectsJson() && ! $request->inertia()) {
            return new JsonResponse(['error' => 'channels_error', 'reason' => $exception->reason, 'message' => $message], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return redirect()->back(fallback: '/app/channels/connections')->withErrors(['channels' => $message]);
    }

    public function message(string $reason): string
    {
        $key = self::MESSAGES[$reason] ?? null;

        return $key === null ? __('channels::channels.errors.generic') : __($key);
    }
}
