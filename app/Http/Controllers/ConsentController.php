<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ConsentRequest;
use FountainTrade\Core\Contracts\Privacy\ConsentChoice;
use FountainTrade\Core\Contracts\Privacy\ConsentLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

final class ConsentController
{
    public function store(ConsentRequest $request, ConsentLog $consentLog): RedirectResponse
    {
        $configured = config('core_privacy.visitor_cookie');
        $cookieName = is_string($configured) && $configured !== '' ? $configured : 'vendolum_visitor';
        $existing = $request->cookie($cookieName);
        $visitorId = is_string($existing) && $existing !== '' ? $existing : (string) Str::uuid();
        $policyVersion = (string) config('core_privacy.policy_version');

        $consentLog->record(new ConsentChoice(
            categories: $request->categories(),
            policyVersion: $policyVersion,
            source: $request->string('source')->toString() ?: 'banner',
            visitorId: $visitorId,
        ));

        $minutes = max(1, (int) config('core_privacy.visitor_cookie_lifetime_days')) * 24 * 60;

        return back()->withCookie(cookie(
            name: $cookieName,
            value: $visitorId,
            minutes: $minutes,
            path: '/',
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }
}
