<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Modules\ModuleManager;
use App\Modules\ModuleManifest;
use Inertia\Inertia;
use Inertia\Response;

final readonly class ModuleController
{
    public function __invoke(ModuleManager $modules): Response
    {
        return Inertia::render('admin/Modules', [
            'modules' => array_values(array_map(static fn (ModuleManifest $module): array => [
                'name' => $module->name,
                'version' => $module->version,
                'description' => $module->description,
                'requires' => $module->requires,
                'plans' => $module->plans,
                'features' => array_keys($module->features),
                'permissions' => count($module->permissions),
            ], $modules->all())),
        ]);
    }
}
