<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

use Closure;
use Illuminate\Support\Facades\Log;

final readonly class RequiresFeature
{
    public function __construct(
        public string $flag,
        public ?FeatureContext $context = null,
    ) {}

    public function handle(object $job, Closure $next): mixed
    {
        if (app(FeatureFlags::class)->active($this->flag, $this->context)) {
            return $next($job);
        }

        Log::info('feature_flag.job_skipped', ['flag' => $this->flag, 'job' => $job::class]);

        if (method_exists($job, 'delete')) {
            $job->delete();
        }

        return null;
    }
}
