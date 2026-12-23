<?php

use Illuminate\Support\Facades\Route;
use LorePort\Statamic\Http\Controllers\BooksController;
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
// A fresh form token for a form on an old cached page.
Route::post('token', [SignupController::class, 'token'])->withoutMiddleware($csrf)->middleware('throttle:30,1');
Route::get('{file}', [SignupController::class, 'asset'])->where('file', 'form\.(css|js)|books\.css');

// Books: LorePort's signed webhook (no CSRF token: LorePort's signature instead), and the copied covers.
Route::post('webhook', [BooksController::class, 'webhook'])->withoutMiddleware($csrf);
Route::get('covers/{file}', [BooksController::class, 'cover'])->where('file', '[0-9a-f]{64}\.(jpg|png|webp|gif)');
