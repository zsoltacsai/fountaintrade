<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Concerns;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Inertia\Inertia;

trait ChoosesResponseFormat
{
    private function wantsJson(Request $request): bool
    {
        return $request->wantsJson() && ! $request->inertia();
    }

    private function toast(string $type, string $message): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }

    private function rejectWith(Request $request, int $status, string $message): never
    {
        if ($this->wantsJson($request)) {
            abort($status, $message);
        }

        $this->toast('error', $message);

        throw new HttpResponseException(back());
    }
}
