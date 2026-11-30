<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLocaleRequest;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Inertia\Inertia;

final class LocaleController extends Controller
{
    public function update(UpdateLocaleRequest $request, LocaleRegistry $locales): RedirectResponse|JsonResponse
    {
        $locale = $request->string('locale')->toString();

        $user = $request->user();

        if ($user !== null) {
            $user->update(['locale' => $locale]);
        }

        $request->session()->put('locale', $locale);
        App::setLocale($locale);
        Carbon::setLocale($locale);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'locale' => $locale,
                'intlLocale' => $locales->get($locale)->intlLocale,
                'message' => __('core::i18n.updated'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core::i18n.updated')]);

        $target = $this->localizedReferer($request, $locale);

        return $target === null ? back() : redirect($target);
    }

    private function localizedReferer(Request $request, string $locale): ?string
    {
        $referer = $request->headers->get('referer');

        if (! is_string($referer) || $referer === '') {
            return null;
        }

        $path = parse_url($referer, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return null;
        }

        $segments = array_values(array_filter(
            explode('/', trim($path, '/')),
            static fn (string $segment): bool => $segment !== '',
        ));

        if ($segments === [] || ! in_array($segments[0], array_keys((array) config('locales.supported', [])), true)) {
            return null;
        }

        $segments[0] = $locale;
        $query = parse_url($referer, PHP_URL_QUERY);

        return '/'.implode('/', $segments).(is_string($query) && $query !== '' ? '?'.$query : '');
    }
}
