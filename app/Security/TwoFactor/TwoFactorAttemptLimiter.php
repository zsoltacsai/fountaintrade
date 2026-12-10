<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Events\TwoFactorLockedOut;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Validation\ValidationException;

final readonly class TwoFactorAttemptLimiter
{
    public function __construct(
        private RateLimiter $limiter,
        private Dispatcher $events,
    ) {}

    public function ensureNotLocked(User $user, string $field, ?string $errorBag = null): void
    {
        $key = $this->key($user);

        if (! $this->limiter->tooManyAttempts($key, $this->maxAttempts())) {
            return;
        }

        $seconds = $this->limiter->availableIn($key);

        $exception = ValidationException::withMessages([
            $field => [__('two_factor.error.locked', ['minutes' => max(1, (int) ceil($seconds / 60))])],
        ]);

        throw $errorBag === null ? $exception : $exception->errorBag($errorBag);
    }

    public function hit(User $user, string $stage): void
    {
        $key = $this->key($user);
        $attempts = $this->limiter->hit($key, max(1, (int) config('two-factor.lockout.decay_seconds', 900)));

        if ($attempts === $this->maxAttempts()) {
            $this->events->dispatch(new TwoFactorLockedOut(
                userId: (int) $user->getKey(),
                stage: $stage,
                retryAfterSeconds: $this->limiter->availableIn($key),
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    public function clear(User $user): void
    {
        $this->limiter->clear($this->key($user));
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('two-factor.lockout.max_attempts', 10));
    }

    private function key(User $user): string
    {
        return 'two-factor-lockout:'.$user->getKey();
    }
}
