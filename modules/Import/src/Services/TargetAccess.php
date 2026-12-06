<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class TargetAccess
{
    public function __construct(
        private TargetRegistry $registry,
        private Entitlements $entitlements,
        private FeatureFlags $features,
        private TenantPermissions $permissions,
    ) {}

    /**
     * @return list<ImportTarget>
     */
    public function visibleTo(User $user): array
    {
        return array_values(array_filter(
            $this->registry->all(),
            fn (ImportTarget $target): bool => $this->denial($target, $user) === null,
        ));
    }

    public function authorize(string $key, User $user): ImportTarget
    {
        $target = $this->registry->find($key);

        if ($target === null) {
            throw new HttpException(404);
        }

        $denial = $this->denial($target, $user);

        if ($denial !== null) {
            throw new HttpException($denial);
        }

        return $target;
    }

    private function denial(ImportTarget $target, User $user): ?int
    {
        if (! $this->features->active($target->featureFlag())) {
            return 404;
        }

        if (! $this->entitlements->hasModule('import') || ! $this->entitlements->hasModule($target->module())) {
            return 403;
        }

        return $this->permissions->allows($user, $target->requiredPermission()) ? null : 403;
    }
}
