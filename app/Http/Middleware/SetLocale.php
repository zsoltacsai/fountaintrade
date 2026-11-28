<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

final readonly class SetLocale
{
    public function __construct(
        private LocaleResolver $resolver,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolver->resolve($request);

        App::setLocale($locale);
        Carbon::setLocale($locale);
        View::share('currentLocale', $locale);

        return $next($request);
    }
}
