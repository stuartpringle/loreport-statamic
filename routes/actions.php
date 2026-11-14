<?php

use Illuminate\Support\Facades\Route;
use LorePort\Statamic\Http\Controllers\SignupController;

// Under Statamic's action prefix: /!/loreport/...
//
// The signup form uses its own signed token (FormToken) instead of Laravel's
// CSRF token, which goes stale on statically cached pages. Laravel 13 calls
// the CSRF middleware PreventRequestForgery; Laravel 12, ValidateCsrfToken.
$csrf = array_values(array_filter([
    'Illuminate\Foundation\Http\Middleware\PreventRequestForgery',
    'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken',
    'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken',
    'App\Http\Middleware\VerifyCsrfToken',
], 'class_exists'));

Route::post('signup', [SignupController::class, 'store'])->withoutMiddleware($csrf);
Route::get('{file}', [SignupController::class, 'asset'])->where('file', 'form\.(css|js)');
