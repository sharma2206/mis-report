<?php

use App\Http\Controllers\Api\MISController;
use Illuminate\Support\Facades\Route;

Route::get('/print/{branch}/{date}', [MISController::class, 'printPreview'])
    ->middleware(['tenant', 'user.active', 'password.current', 'branch.access', 'permission:mis_report.export|mis_report.print', 'throttle:10,1'])
    ->where('branch', 'chromepet|oragadam')
    ->where('date', '\d{4}-\d{2}-\d{2}');

// SPA catch-all — serve React app for every other GET request (React Router handles client-side routing)
Route::get('/{any}', fn() => view('app'))->where('any', '(?!api(?:/|$)).*');
