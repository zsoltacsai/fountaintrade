<?php

declare(strict_types=1);

namespace FountainTrade\Core\Onboarding;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Onboarding\OnboardingProgress;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStatus;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\OnboardingStepState;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class OnboardingWizard implements OnboardingProgress
{
    public const string FLAG = 'core.onboarding';

    public const string VIEW_PERMISSION = 'core.settings.view';

    public const string MANAGE_PERMISSION = 'core.settings.manage';

    public const string WIZARD_KEY = '_wizard';

    public const string OFFER_KEY = '_offered';

    public function __construct(
        private Container $container,
        private FeatureFlags $features,
        private TenantContext $tenantContext,
        private Entitlements $entitlements,
        private AuditLog $audit,
    ) {}

    /**
     * @return array{dismissed: bool, can_manage: bool, total: int, done: int, steps: list<array<string, mixed>>}
     */
    public function overview(): array
    {
        $this->authorize(self::VIEW_PERMISSION);

        $states = $this->states();
        $steps = array_map(fn (OnboardingStep $step): array => $this->present($step, $states[$step->key()] ?? null), $this->available($states));
        $done = count(array_filter($steps, static fn (array $step): bool => $step['status'] !== OnboardingStatus::Pending->value));

        return [
            'dismissed' => isset($states[self::WIZARD_KEY]),
            'can_manage' => Gate::allows(self::MANAGE_PERMISSION),
            'total' => count($steps),
            'done' => $done,
            'steps' => $steps,
        ];
    }

    public function summary(): ?array
    {
        if (! $this->isOpenForTenant() || ! Gate::allows(self::VIEW_PERMISSION)) {
            return null;
        }

        $states = $this->states();

        if (isset($states[self::WIZARD_KEY])) {
            return null;
        }

        $steps = $this->available($states);
        $remaining = count(array_filter($steps, static fn (OnboardingStep $step): bool => ! isset($states[$step->key()])));

        if ($remaining === 0) {
            return null;
        }

        return [
            'total' => count($steps),
            'done' => count($steps) - $remaining,
            'remaining' => $remaining,
            'can_manage' => Gate::allows(self::MANAGE_PERMISSION),
        ];
    }

    public function claimFirstOffer(User $actor): bool
    {
        if ($this->summary() === null || ! Gate::allows(self::MANAGE_PERMISSION)) {
            return false;
        }

        if (OnboardingStepState::query()->where('step', self::OFFER_KEY)->exists()) {
            return false;
        }

        try {
            OnboardingStepState::query()->create(['step' => self::OFFER_KEY, 'status' => OnboardingStatus::Completed, 'actor_id' => $actor->id]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function apply(string $key, array $input, User $actor): array
    {
        $this->authorize(self::MANAGE_PERMISSION);

        $step = $this->step($key);

        Gate::authorize($step->permission());

        $validated = Validator::make($input, $step->rules())->validate();

        DB::transaction(function () use ($step, $validated, $actor): void {
            $step->apply($actor, $validated);
            $this->remember($step->key(), OnboardingStatus::Completed, $actor);
        });

        $this->record('onboarding.step.completed', $actor, ['step' => $step->key()]);

        return $this->present($step, $this->states()[$step->key()] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    public function skip(string $key, User $actor): array
    {
        $this->authorize(self::MANAGE_PERMISSION);

        $step = $this->step($key);

        Gate::authorize($step->permission());

        if (($this->states()[$step->key()]->status ?? null) === OnboardingStatus::Completed) {
            return $this->present($step, $this->states()[$step->key()]);
        }

        $this->remember($step->key(), OnboardingStatus::Skipped, $actor);
        $this->record('onboarding.step.skipped', $actor, ['step' => $step->key()]);

        return $this->present($step, $this->states()[$step->key()] ?? null);
    }

    public function dismiss(User $actor): void
    {
        $this->authorize(self::MANAGE_PERMISSION);

        $this->remember(self::WIZARD_KEY, OnboardingStatus::Completed, $actor);
        $this->record('onboarding.dismissed', $actor, []);
    }

    public function restore(User $actor): void
    {
        $this->authorize(self::MANAGE_PERMISSION);

        OnboardingStepState::query()->where('step', self::WIZARD_KEY)->delete();
        $this->record('onboarding.restored', $actor, []);
    }

    /**
     * @param  array<string, OnboardingStepState>  $states
     * @return list<OnboardingStep>
     */
    private function available(array $states): array
    {
        $steps = [];

        foreach ($this->container->tagged(OnboardingStep::TAG) as $step) {
            if (! $step instanceof OnboardingStep || ! $this->offered($step, isset($states[$step->key()]))) {
                continue;
            }

            $steps[$step->key()] = $step;
        }

        uasort($steps, static fn (OnboardingStep $a, OnboardingStep $b): int => [$a->order(), $a->key()] <=> [$b->order(), $b->key()]);

        return array_values($steps);
    }

    private function offered(OnboardingStep $step, bool $handled): bool
    {
        $feature = $step->feature();
        $module = $step->module();

        return ($feature === null || $this->features->active($feature))
            && ($module === null || $this->entitlements->hasModule($module))
            && ($handled || $step->isRelevant());
    }

    private function step(string $key): OnboardingStep
    {
        foreach ($this->available($this->states()) as $step) {
            if ($step->key() === $key) {
                return $step;
            }
        }

        throw new NotFoundHttpException(__('core::onboarding.errors.unknown_step'));
    }

    /**
     * @return array<string, OnboardingStepState>
     */
    private function states(): array
    {
        $states = [];

        foreach (OnboardingStepState::query()->get() as $state) {
            $states[$state->step] = $state;
        }

        return $states;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(OnboardingStep $step, ?OnboardingStepState $state): array
    {
        $route = $step->settingsRoute();

        return [
            'key' => $step->key(),
            'title' => $step->title(),
            'description' => $step->description(),
            'status' => ($state->status ?? OnboardingStatus::Pending)->value,
            'can_apply' => Gate::allows(self::MANAGE_PERMISSION) && Gate::allows($step->permission()),
            'settings_url' => $route !== null && Route::has($route) ? route($route) : null,
            'current' => $step->current(),
            'options' => $step->options(),
        ];
    }

    private function remember(string $step, OnboardingStatus $status, User $actor): void
    {
        try {
            OnboardingStepState::query()->updateOrCreate(['step' => $step], ['status' => $status, 'actor_id' => $actor->id]);
        } catch (UniqueConstraintViolationException) {
            OnboardingStepState::query()->where('step', $step)->update(['status' => $status->value, 'actor_id' => $actor->id]);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, User $actor, array $context): void
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'onboarding',
            subjectId: $tenantId,
            context: $context,
            occurredAt: now()->toImmutable(),
        ));
    }

    private function isOpenForTenant(): bool
    {
        $tenantId = $this->tenantContext->currentTenantId();

        return $tenantId !== null && $tenantId !== '' && $this->features->active(self::FLAG);
    }

    /**
     * @throws AccessDeniedHttpException
     */
    private function authorize(string $permission): void
    {
        if (! $this->isOpenForTenant()) {
            throw new AccessDeniedHttpException(__('core::onboarding.errors.unavailable'));
        }

        Gate::authorize($permission);
    }
}
