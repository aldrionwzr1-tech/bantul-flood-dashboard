<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/api/dashboard', [DashboardController::class, 'data'])->name('dashboard.data');
Route::get('/api/geospatial/layers', [DashboardController::class, 'layers'])->name('geospatial.layers');
Route::get('/api/geospatial/layers/{layer}', [DashboardController::class, 'layer'])->name('geospatial.layer');
