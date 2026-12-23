<?php

use Illuminate\Support\Facades\Route;
use LorePort\Statamic\Http\Controllers\CP\EmbedController;
use LorePort\Statamic\Http\Controllers\CP\SettingsController;

// Settings: connection, forms, popup and help. The rest are LorePort's own
// pages in a frame (D-031 in LorePort's repository), one per item in
// LorePort's menu (Menu, from GET /embed-menu).
// The menu highlights an item when the address starts with its own, so
// Settings has its own address rather than /loreport (which all pages share).
Route::get('loreport', fn () => redirect()->to(cp_route('loreport.embedded', array_key_first(app(\LorePort\Statamic\Menu::class)->pages()))))->name('loreport.home');
Route::get('loreport/settings', [SettingsController::class, 'index'])->name('loreport.index');
Route::post('loreport/connect', [SettingsController::class, 'connect'])->name('loreport.connect');
Route::post('loreport/disconnect', [SettingsController::class, 'disconnect'])->name('loreport.disconnect');
Route::post('loreport/books/sync', [SettingsController::class, 'syncBooks'])->name('loreport.books.sync');
Route::post('loreport/forms/import', [SettingsController::class, 'importForm'])->name('loreport.forms.import');
Route::post('loreport/embed-link', [EmbedController::class, 'link'])->name('loreport.embed-link');
Route::get('loreport/{page}', [EmbedController::class, 'show'])->where('page', '[a-z0-9-]+')->name('loreport.embedded');
