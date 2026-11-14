<?php

use Illuminate\Support\Facades\Route;
use LorePort\Statamic\Http\Controllers\CP\DashboardController;
use LorePort\Statamic\Http\Controllers\CP\SubscribersController;

Route::get('loreport', [DashboardController::class, 'index'])->name('loreport.index');

Route::prefix('loreport/subscribers')->name('loreport.subscribers.')->group(function () {
    Route::get('/', [SubscribersController::class, 'index'])->name('index');
    Route::post('/', [SubscribersController::class, 'store'])->name('store');
    Route::get('{subscriber}', [SubscribersController::class, 'show'])->name('show');
    Route::post('{subscriber}', [SubscribersController::class, 'update'])->name('update');
    Route::post('{subscriber}/unsubscribe', [SubscribersController::class, 'unsubscribe'])->name('unsubscribe');
    Route::post('{subscriber}/tags', [SubscribersController::class, 'tag'])->name('tag');
    Route::post('{subscriber}/tags/remove', [SubscribersController::class, 'untag'])->name('untag');
});
