<?php

declare(strict_types=1);

namespace FountainTrade\Core\Features;

use App\Modules\ModuleFeature;
use App\Modules\ModuleManager;

final class FeatureCatalog
{
    /** @var array<string, ModuleFeature>|null */
    private ?array $definitions = null;

    public function __construct(private readonly ModuleManager $modules) {}

    /**
     * @return array<string, ModuleFeature>
     */
    public function all(): array
    {
        if ($this->definitions === null) {
            $definitions = [];

            foreach ($this->modules->all() as $module) {
                $definitions = [...$definitions, ...$module->features];
            }

            ksort($definitions);
            $this->definitions = $definitions;
        }

        return $this->definitions;
    }

    public function has(string $flag): bool
    {
        return isset($this->all()[$flag]);
    }

    public function define(ModuleFeature $feature): void
    {
        $definitions = $this->all();
        $definitions[$feature->name] = $feature;
        ksort($definitions);

        $this->definitions = $definitions;
    }
}
