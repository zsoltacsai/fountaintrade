<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLocaleRequest;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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

        return back();
    }
}
