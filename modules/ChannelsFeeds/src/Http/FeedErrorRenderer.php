<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http;

use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class FeedErrorRenderer
{
    private const array NOT_FOUND = ['feed_not_found', 'feature_disabled'];

    private const array FORBIDDEN = ['module_not_entitled'];

    private const array MESSAGES = [
        'invalid_name' => 'channels-feeds::feeds.errors.invalid_name',
        'invalid_locale' => 'channels-feeds::feeds.errors.invalid_locale',
        'invalid_currency' => 'channels-feeds::feeds.errors.invalid_currency',
        'invalid_template' => 'channels-feeds::feeds.errors.invalid_template',
        'name_taken' => 'channels-feeds::feeds.errors.name_taken',
        'profile_limit_reached' => 'channels-feeds::feeds.errors.profile_limit_reached',
        'invalid_format' => 'channels-feeds::feeds.errors.invalid_format',
        'invalid_additional_images' => 'channels-feeds::feeds.errors.invalid_additional_images',
        'invalid_promotion' => 'channels-feeds::feeds.errors.invalid_promotion',
        'invalid_promotion_product' => 'channels-feeds::feeds.errors.invalid_promotion_product',
        'invalid_delay' => 'channels-feeds::feeds.errors.invalid_delay',
        'invalid_brand' => 'channels-feeds::feeds.errors.invalid_brand',
        'invalid_scope' => 'channels-feeds::feeds.errors.invalid_scope',
        'invalid_category' => 'channels-feeds::feeds.errors.invalid_category',
        'invalid_selection' => 'channels-feeds::feeds.errors.invalid_selection',
        'invalid_action' => 'channels-feeds::feeds.errors.invalid_action',
        'selection_limit_reached' => 'channels-feeds::feeds.errors.selection_limit_reached',
    ];

    public function __construct(private ExceptionHandler $handler) {}

    public function render(InvalidFeedOperation $exception, Request $request): Response
    {
        if (in_array($exception->reason(), self::NOT_FOUND, true)) {
            return $this->handler->render($request, new NotFoundHttpException);
        }

        if (in_array($exception->reason(), self::FORBIDDEN, true)) {
            return $this->handler->render($request, new AccessDeniedHttpException);
        }

        $key = self::MESSAGES[$exception->reason()] ?? null;
        $message = $key === null ? __('channels-feeds::feeds.errors.generic') : __($key);

        if ($request->expectsJson() && ! $request->inertia()) {
            return new JsonResponse(['error' => 'feed_error', 'reason' => $exception->reason(), 'message' => $message], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return redirect()->back(fallback: '/app/channels/feeds')->withErrors(['feeds' => $message]);
    }
}
