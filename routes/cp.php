<?php

use Illuminate\Support\Facades\Route;
use LorePort\Statamic\Http\Controllers\CP\EmbedController;
use LorePort\Statamic\Http\Controllers\CP\WebsiteController;

// Website: connection, forms, popup and help. The rest are LorePort's own
// pages in a frame (D-031 in LorePort's repository).
Route::get('loreport', [WebsiteController::class, 'index'])->name('loreport.index');
Route::post('loreport/connect', [WebsiteController::class, 'connect'])->name('loreport.connect');
Route::post('loreport/disconnect', [WebsiteController::class, 'disconnect'])->name('loreport.disconnect');
Route::post('loreport/embed-link', [EmbedController::class, 'link'])->name('loreport.embed-link');
Route::get('loreport/{section}', [EmbedController::class, 'show'])->where('section', 'subscribers|lists|newsletters')->name('loreport.embedded');
