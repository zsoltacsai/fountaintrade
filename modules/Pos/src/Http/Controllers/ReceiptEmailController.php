<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use FountainTrade\Pos\Http\Requests\SendReceiptEmailRequest;
use FountainTrade\Pos\Receipts\DocumentTerm;
use FountainTrade\Pos\Receipts\ReceiptEmailer;
use FountainTrade\Pos\Settings\PosSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final readonly class ReceiptEmailController
{
    public function __construct(private ReceiptEmailer $emailer, private PosSettings $settings) {}

    public function store(SendReceiptEmailRequest $request, int $sale): JsonResponse|RedirectResponse
    {
        Gate::authorize('pos.sales.view');

        $user = $request->user();
        $sent = $this->emailer->sendForSale($sale, (string) $request->validated('email'), $user instanceof User ? $user->id : null, 'online');

        abort_unless($sent, 404);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['queued' => true], 202);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $this->settings->documentKind()->text(DocumentTerm::EmailSent)]);

        return redirect()->route('pos.sales.show', ['sale' => $sale]);
    }
}
