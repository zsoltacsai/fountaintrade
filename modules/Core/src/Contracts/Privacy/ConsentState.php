<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Illuminate\Http\Request;

interface ConsentState
{
    /**
     * @return non-empty-string
     */
    public function cookieName(): string;

    public function decision(Request $request): ConsentDecision;

    public function allows(Request $request, ConsentCategory $category): bool;

    public function globalPrivacyControl(Request $request): bool;

    public function encode(ConsentChoice $choice): string;
}
