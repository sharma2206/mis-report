<?php

use App\Http\Controllers\Api\BusinessReviewController as Report;
use App\Http\Controllers\Api\BusinessReviewExportController as Export;
use App\Http\Controllers\Api\BusinessReviewMappingController as Mapping;
use App\Http\Controllers\Api\BusinessReviewWorkflowController as Workflow;
use App\Services\BusinessReview\ReviewMetrics;
use Illuminate\Support\Facades\Route;

Route::prefix('business-review')->middleware(['branch.access', 'department.access', 'permission:brm_report.view'])->group(function () {
    Route::get('/{section}', [Report::class, 'report'])->whereIn('section', array_keys(ReviewMetrics::SECTIONS));
    Route::get('/reconciliation', [Report::class, 'reconciliations']);
    Route::get('/evidence', [Report::class, 'evidence']);
    Route::get('/mappings/{kind}', [Mapping::class, 'index'])->whereIn('kind', ['entity', 'speciality'])->middleware('permission:brm_report.verify');
    Route::post('/mappings/{kind}', [Mapping::class, 'store'])->whereIn('kind', ['entity', 'speciality'])->middleware('permission:brm_report.verify');
    Route::put('/reconciliation/{id}', [Report::class, 'review'])->whereNumber('id')->middleware('permission:brm_report.verify');
    Route::post('/targets', [Workflow::class, 'target'])->middleware('permission:brm_report.manage_targets');
    Route::put('/targets/{id}', [Workflow::class, 'approveTarget'])->whereNumber('id')->middleware('permission:brm_report.approve_targets');
    Route::get('/brm-actions', [Workflow::class, 'actions']);
    Route::get('/brm-actions/{id}', [Workflow::class, 'history'])->whereNumber('id');
    Route::get('/attachments/{id}', [Workflow::class, 'attachment'])->whereNumber('id');
    Route::middleware('permission:brm_report.manage_actions')->group(function () {
        Route::post('/meetings', [Workflow::class, 'meeting']);
        Route::post('/brm-actions', [Workflow::class, 'saveAction']);
        Route::put('/brm-actions/{id}', [Workflow::class, 'saveAction'])->whereNumber('id');
    });
    Route::middleware('permission:brm_report.export')->group(function () {
        Route::post('/exports/{section}', [Export::class, 'create'])->whereIn('section', [...array_keys(ReviewMetrics::SECTIONS), 'brm-actions', 'reconciliation']);
        Route::get('/exports/{ticket}', [Export::class, 'download'])->whereUuid('ticket');
    });
});
