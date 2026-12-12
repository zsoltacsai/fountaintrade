<?php

declare(strict_types=1);

namespace App\Exceptions;

use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final readonly class ErrorPage
{
    /**
     * @var array<int, array{title: string, message: string}>
     */
    private const array TEXTS = [
        401 => ['title' => 'errors.page.401.title', 'message' => 'errors.page.401.message'],
        403 => ['title' => 'errors.page.403.title', 'message' => 'errors.page.403.message'],
        404 => ['title' => 'errors.page.404.title', 'message' => 'errors.page.404.message'],
        410 => ['title' => 'errors.page.410.title', 'message' => 'errors.page.410.message'],
        419 => ['title' => 'errors.page.419.title', 'message' => 'errors.page.419.message'],
        429 => ['title' => 'errors.page.429.title', 'message' => 'errors.page.429.message'],
        500 => ['title' => 'errors.page.500.title', 'message' => 'errors.server'],
        503 => ['title' => 'errors.page.503.title', 'message' => 'errors.page.503.message'],
    ];

    public function render(
        int $status,
        Request $request,
        ?string $reference = null,
        ?string $customMessage = null,
        ?int $retryAfter = null,
    ): Response {
        $this->useRequestLocale($request);

        $texts = self::TEXTS[$status] ?? self::TEXTS[500];
        $headers = $retryAfter === null ? [] : ['Retry-After' => (string) $retryAfter];

        return response()->view('errors.page', [
            'status' => $status,
            'title' => __($texts['title']),
            'message' => $customMessage ?? __($texts['message']),
            'retry' => $retryAfter === null ? null : trans_choice('errors.page.retry_after', $retryAfter, ['seconds' => $retryAfter]),
            'reference' => $reference,
            'support' => $this->support($status, $reference),
            'actions' => $this->actions($status, $request),
        ], $status, $headers);
    }

    public function throttleNotice(Request $request, ?int $retryAfter): string
    {
        $this->useRequestLocale($request);

        return $retryAfter === null
            ? __('errors.page.429.toast_generic')
            : trans_choice('errors.page.429.toast', $retryAfter, ['seconds' => $retryAfter]);
    }

    public function retryAfter(Response $response): ?int
    {
        $value = $response->headers->get('Retry-After');

        if ($value === null || $value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return max(1, (int) $value);
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : max(1, $timestamp - time());
    }

    /**
     * @return list<array{label: string, url: string}>
     */
    private function actions(int $status, Request $request): array
    {
        if ($status === 401) {
            return [['label' => __('errors.page.login'), 'url' => route('login')]];
        }

        if ($status < 500 && $this->isAuthenticated($request)) {
            return [
                ['label' => __('errors.page.dashboard'), 'url' => route('dashboard')],
                ['label' => __('errors.page.home'), 'url' => route('home')],
            ];
        }

        return [['label' => __('errors.page.home'), 'url' => route('home')]];
    }

    /**
     * @return array{address: string, link: string}|null
     */
    private function support(int $status, ?string $reference): ?array
    {
        $address = config('platform.support_email');

        if ($status < 500 || ! is_string($address) || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $subject = $reference === null ? __('errors.support.subject') : __('errors.support.subject_reference', ['reference' => $reference]);

        return [
            'address' => $address,
            'link' => 'mailto:'.$address.'?subject='.rawurlencode($subject),
        ];
    }

    private function isAuthenticated(Request $request): bool
    {
        try {
            return $request->user() !== null;
        } catch (Throwable) {
            return false;
        }
    }

    private function useRequestLocale(Request $request): void
    {
        if (View::shared('currentLocale') !== null) {
            return;
        }

        try {
            App::setLocale(app(LocaleResolver::class)->resolve($request));
        } catch (Throwable) {
            return;
        }
    }
}
