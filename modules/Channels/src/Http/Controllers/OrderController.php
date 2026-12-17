<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ChannelOrderDirectory;
use FountainTrade\Channels\Contracts\OrderLineSummary;
use FountainTrade\Channels\Contracts\OrderSummary;
use FountainTrade\Channels\Http\Requests\ApproveOrderRequest;
use FountainTrade\Channels\Http\Requests\ApproveOrdersRequest;
use FountainTrade\Channels\Http\Requests\OrderListRequest;
use FountainTrade\Channels\Http\Requests\RejectOrderRequest;
use FountainTrade\Channels\Services\OrderApprovalResult;
use FountainTrade\Channels\Services\OrderApprovals;
use FountainTrade\Channels\Services\OrderDocumentResult;
use FountainTrade\Channels\Services\OrderDocuments;
use FountainTrade\Channels\Services\OrderShortage;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class OrderController
{
    public function __construct(private ChannelOrderDirectory $orders, private OrderApprovals $approvals, private OrderDocuments $documents) {}

    public function index(OrderListRequest $request): JsonResponse
    {
        $page = $this->orders->list(
            $request->filled('status') ? $request->string('status')->toString() : null,
            $request->filled('number') ? $request->string('number')->toString() : null,
            $request->filled('from') ? CarbonImmutable::parse($request->string('from')->toString())->startOfDay() : null,
            $request->filled('to') ? CarbonImmutable::parse($request->string('to')->toString())->endOfDay() : null,
            $request->integer('page', 1),
            $request->integer('per_page', 25),
        );

        return response()->json([
            'data' => array_map($this->summary(...), $page->items),
            'total' => $page->total,
            'page' => $page->page,
            'per_page' => $page->perPage,
        ])->header('Cache-Control', 'no-store');
    }

    public function show(int $order): JsonResponse
    {
        $detail = $this->orders->find($order);

        return response()->json([
            'data' => [
                ...$this->summary($detail->summary),
                'net_total' => $detail->netTotalMinor,
                'tax_total' => $detail->taxTotalMinor,
                'shipping_gross' => $detail->shippingGrossMinor,
                'version' => $detail->version,
                'buyer' => $detail->buyer,
                'buyer_note' => $detail->buyerNote,
                'payment_method_title' => $detail->paymentMethodTitle,
                'customer_id' => $detail->customerId,
                'invoice_id' => $detail->invoiceId,
                'lines' => array_map(static fn (OrderLineSummary $line): array => [
                    'kind' => $line->kind,
                    'sku' => $line->sku,
                    'name' => $line->name,
                    'quantity' => $line->quantity,
                    'line_gross' => $line->lineGrossMinor,
                    'vat_rate_basis_points' => $line->vatRateBasisPoints,
                    'product_id' => $line->productId,
                ], $detail->lines),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function approve(ApproveOrderRequest $request, int $order): JsonResponse
    {
        return $this->respond($this->approvals->approve($order, $request->string('operation_key')->toString()));
    }

    public function reject(RejectOrderRequest $request, int $order): JsonResponse
    {
        return $this->respond($this->approvals->reject($order, $request->string('reason')->toString(), $request->string('operation_key')->toString()));
    }

    public function linkCustomer(int $order): JsonResponse
    {
        return $this->documentResponse($this->documents->linkCustomer($order));
    }

    public function createInvoiceDraft(int $order): JsonResponse
    {
        return $this->documentResponse($this->documents->createInvoiceDraft($order));
    }

    public function approveMany(ApproveOrdersRequest $request): JsonResponse
    {
        $results = $this->approvals->approveMany(
            array_values(array_map('intval', $request->array('order_ids'))),
            $request->string('operation_key')->toString(),
        );

        $rows = [];

        foreach ($results as $orderId => $result) {
            $rows[] = $result instanceof OrderApprovalResult
                ? ['order_id' => $orderId, ...$this->result($result)]
                : ['order_id' => $orderId, 'status' => 'failed', 'reason' => $result, 'shortages' => []];
        }

        return response()->json(['data' => $rows])->header('Cache-Control', 'no-store');
    }

    private function respond(OrderApprovalResult $result): JsonResponse
    {
        return response()->json(
            $this->result($result),
            $result->succeeded() ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY,
        )->header('Cache-Control', 'no-store');
    }

    private function documentResponse(OrderDocumentResult $result): JsonResponse
    {
        return response()->json([
            'order_id' => $result->orderId,
            'customer_id' => $result->customerId,
            'invoice_id' => $result->invoiceId,
            'created' => $result->created,
        ], $result->created ? Response::HTTP_CREATED : Response::HTTP_OK)->header('Cache-Control', 'no-store');
    }

    /**
     * @return array<string, mixed>
     */
    private function result(OrderApprovalResult $result): array
    {
        return [
            'order_id' => $result->orderId,
            'status' => $result->succeeded() ? $result->status : 'insufficient_stock',
            'replayed' => $result->replayed,
            'movement_ids' => $result->movementIds,
            'shortages' => array_map(static fn (OrderShortage $shortage): array => [
                'product_id' => $shortage->productId,
                'requested' => $shortage->requested,
                'available' => $shortage->available,
            ], $result->shortages),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(OrderSummary $summary): array
    {
        return [
            'id' => $summary->id,
            'connection_id' => $summary->connectionId,
            'number' => $summary->number,
            'status' => $summary->status,
            'external_status' => $summary->externalStatus,
            'currency_code' => $summary->currencyCode,
            'gross_total' => $summary->grossTotalMinor,
            'attention' => $summary->attention,
            'changed_after_approval' => $summary->changedAfterApproval,
            'placed_at' => $summary->placedAt->toIso8601String(),
        ];
    }
}
