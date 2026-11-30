<?php

return [
    'models' => ['role' => App\Models\Role::class, 'permission' => App\Models\Permission::class],
    'table_names' => [
        'roles' => 'roles', 'permissions' => 'permissions', 'model_has_roles' => 'model_has_roles',
        'model_has_permissions' => 'model_has_permissions', 'role_has_permissions' => 'role_has_permissions',
    ],
    'column_names' => ['model_morph_key' => 'model_id', 'team_foreign_key' => 'team_id'],
    // All entry points use the application's tenant, expiry and active-status checks.
    'register_permission_check_method' => false,
];
