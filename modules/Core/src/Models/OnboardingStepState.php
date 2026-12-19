<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Onboarding\OnboardingStatus;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $step
 * @property OnboardingStatus $status
 * @property int|null $actor_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['step', 'status', 'actor_id'])]
final class OnboardingStepState extends Model
{
    use BelongsToTenant;

    protected $table = 'core_onboarding_steps';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => OnboardingStatus::class];
    }
}
