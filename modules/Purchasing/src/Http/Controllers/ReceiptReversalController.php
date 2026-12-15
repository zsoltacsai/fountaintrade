<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Controllers;

use App\Models\User;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Http\PurchaseErrors;
use FountainTrade\Purchasing\Http\ReceiptPresenter;
use FountainTrade\Purchasing\Http\Requests\ReverseReceiptRequest;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Purchasing\ReverseReceipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final readonly class ReceiptReversalController
{
    public function __construct(private ReverseReceipt $reversal) {}

    public function __invoke(ReverseReceiptRequest $request, Receipt $receipt): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.receipts.reverse');

        /** @var array{reason: string} $validated */
        $validated = $request->validated();
        $actor = $request->user();

        try {
            $outcome = $this->reversal->complete($receipt, $validated['reason'], $actor instanceof User ? $actor->id : null);
        } catch (InvalidPurchase $exception) {
            throw PurchaseErrors::toValidation($exception);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'receipt' => ReceiptPresenter::present($outcome->receipt, app()->getLocale()),
                'replayed' => $outcome->replayed,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.receipt_reversed', ['id' => $outcome->receipt->id])]);

        return redirect()->route('purchasing.index');
    }
}
