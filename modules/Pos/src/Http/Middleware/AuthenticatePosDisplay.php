<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Pos\Display\DisplayRelay;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class AuthenticatePosDisplay
{
    public const string FLAG = 'pos.customer-display';

    public function __construct(
        private DisplayRelay $relay,
        private FeatureFlags $features,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        $token = $request->bearerToken();
        $session = $token === null ? null : $this->relay->authenticate($token);

        if ($session === null) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'The display token is missing, unknown or expired.'], 401)
                ->header('Cache-Control', 'no-store');
        }

        if (! $this->features->active(self::FLAG, new FeatureContext($session['tenant']))) {
            throw new NotFoundHttpException;
        }

        $request->attributes->set('pos.display', $session);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
