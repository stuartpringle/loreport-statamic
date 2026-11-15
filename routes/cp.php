<?php

use Illuminate\Support\Facades\Route;
use LorePort\Statamic\Http\Controllers\CP\EmbedController;
use LorePort\Statamic\Http\Controllers\CP\SettingsController;

// Settings: connection, forms, popup and help. The rest are LorePort's own
// pages in a frame (D-031 in LorePort's repository).
// The menu highlights an item when the address starts with its own, so
// Settings has its own address rather than /loreport (which all pages share).
Route::get('loreport', fn () => redirect()->to(cp_route('loreport.embedded', 'subscribers')))->name('loreport.home');
Route::get('loreport/settings', [SettingsController::class, 'index'])->name('loreport.index');
Route::post('loreport/connect', [SettingsController::class, 'connect'])->name('loreport.connect');
Route::post('loreport/disconnect', [SettingsController::class, 'disconnect'])->name('loreport.disconnect');
Route::post('loreport/embed-link', [EmbedController::class, 'link'])->name('loreport.embed-link');
Route::get('loreport/{section}', [EmbedController::class, 'show'])->where('section', 'subscribers|lists|newsletters')->name('loreport.embedded');
