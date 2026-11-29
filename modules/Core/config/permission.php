<?php

declare(strict_types=1);

use FountainTrade\Core\Authorization\TenantContextTeamResolver;
use FountainTrade\Core\Models\Permission;
use FountainTrade\Core\Models\Role;

return [
    'models' => [
        'permission' => Permission::class,
        'role' => Role::class,
        'team' => null,
        'default_model' => null,
    ],

    'table_names' => [
        'roles' => 'core_roles',
        'permissions' => 'core_permissions',
        'model_has_permissions' => 'core_model_has_permissions',
        'model_has_roles' => 'core_model_has_roles',
        'role_has_permissions' => 'core_role_has_permissions',
    ],

    'column_names' => [
        'role_pivot_key' => 'role_id',
        'permission_pivot_key' => 'permission_id',
        'model_morph_key' => 'model_id',
        'team_foreign_key' => 'tenant_id',
    ],

    'register_permission_check_method' => false,

    'register_octane_reset_listener' => false,

    'events_enabled' => false,

    'teams' => true,

    'team_resolver' => TenantContextTeamResolver::class,

    'use_passport_client_credentials' => false,

    'display_permission_in_exception' => false,

    'display_role_in_exception' => false,

    'enable_wildcard_permission' => false,

    'cache' => [
        'expiration_time' => 86400,
        'key' => 'core:permissions:catalog:v1',
        'store' => 'default',
    ],
];
