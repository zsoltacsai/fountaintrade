<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ConsentRequest;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\ConsentChoice;
use FountainTrade\Core\Contracts\Privacy\ConsentLog;
use FountainTrade\Core\Contracts\Privacy\ConsentState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

final class ConsentController
{
    public function store(ConsentRequest $request, ConsentLog $consentLog, ConsentState $consentState): RedirectResponse
    {
        $configured = config('core_privacy.visitor_cookie');
        $cookieName = is_string($configured) && $configured !== '' ? $configured : 'vendolum_visitor';
        $existing = $request->cookie($cookieName);
        $visitorId = is_string($existing) && $existing !== '' ? $existing : (string) Str::uuid();
        $policyVersion = (string) config('core_privacy.policy_version');
        $globalPrivacyControl = $consentState->globalPrivacyControl($request);

        $categories = $request->categories();

        if ($globalPrivacyControl) {
            foreach (ConsentCategory::optional() as $category) {
                $categories[$category->value] = false;
            }
        }

        $choice = new ConsentChoice(
            categories: $categories,
            policyVersion: $policyVersion,
            source: $request->string('source')->toString() ?: 'banner',
            visitorId: $visitorId,
            globalPrivacyControl: $globalPrivacyControl,
        );

        $consentLog->record($choice);

        $minutes = max(1, (int) config('core_privacy.visitor_cookie_lifetime_days')) * 24 * 60;

        return back()
            ->withCookie($this->cookie($cookieName, $visitorId, $minutes, $request->isSecure()))
            ->withCookie($this->cookie($consentState->cookieName(), $consentState->encode($choice), $minutes, $request->isSecure()));
    }

    /**
     * @param  non-empty-string  $name
     */
    private function cookie(string $name, string $value, int $minutes, bool $secure): Cookie
    {
        return cookie(
            name: $name,
            value: $value,
            minutes: $minutes,
            path: '/',
            secure: $secure,
            httpOnly: true,
            sameSite: 'lax',
        );
    }
}
