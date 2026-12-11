<?php

use App\Http\Controllers\Api\MasterController;
use App\Services\MasterService;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware(['auth:sanctum', 'tenant', 'user.active', 'password.current', 'throttle:120,1'])->group(function () {
    foreach (array_keys(MasterService::MODELS) as $master) {
        $prefix = 'permission:master_'.str_replace('-', '_', $master).'.';
        $endpoints = [
            ['get', '', 'index', 'view'], ['get', '/options', 'options', 'view'],
            ['get', '/export', 'export', 'export'], ['post', '/import/preview', 'preview', 'import'],
            ['post', '/import', 'import', 'import'], ['post', '', 'store', 'create'],
            ['get', '/{id}', 'show', 'view'], ['put', '/{id}', 'update', 'edit'],
            ['patch', '/{id}/status', 'status', 'edit'], ['delete', '/{id}', 'destroy', 'delete'],
        ];
        if ($master === 'roles') {
            $endpoints[] = ['put', '/{id}/permissions', 'sync', 'edit'];
            $endpoints[] = ['post', '/{id}/permissions', 'assign', 'edit'];
        }
        foreach ($endpoints as [$method, $suffix, $handler, $action]) {
            $route = Route::$method($master.$suffix, [MasterController::class, $handler])
                ->defaults('master', $master)->whereNumber('id')->middleware($prefix.$action);
            if ($action === 'import') {
                $route->middleware($prefix.'create');
            }
            if ($master === 'permissions' && ! in_array($action, ['view', 'export'], true)) {
                $route->middleware('permission:system.admin');
            }
        }
    }
});
