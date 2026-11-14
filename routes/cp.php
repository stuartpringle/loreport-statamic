<?php

use Illuminate\Support\Facades\Route;
use LorePort\Statamic\Http\Controllers\CP\DashboardController;

Route::get('loreport', [DashboardController::class, 'index'])->name('loreport.index');
