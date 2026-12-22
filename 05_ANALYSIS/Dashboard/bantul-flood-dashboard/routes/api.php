<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataSourceController;
use App\Http\Controllers\RainfallKalurahanController;
use App\Http\Controllers\UpdateNewsController;
use Illuminate\Support\Facades\Route;

// Prefix "/api" ditambahkan otomatis oleh bootstrap/app.php -> endpoint: /api/dashboard
Route::get('/dashboard', [DashboardController::class, 'data'])->name('dashboard.data');
Route::get('/geospatial/layers', [DashboardController::class, 'layers'])->name('geospatial.layers');
Route::get('/geospatial/layers/{layer}', [DashboardController::class, 'layer'])->name('geospatial.layer');

// Peta curah hujan per Kalurahan (observasi stasiun resmi; bukan IDW).
Route::get('/analytics/rainfall-kalurahan', [RainfallKalurahanController::class, 'index'])
    ->name('analytics.rainfall-kalurahan');
Route::get('/analytics/rainfall-kalurahan/meta', [RainfallKalurahanController::class, 'meta'])
    ->name('analytics.rainfall-kalurahan.meta');

// Pembaruan data manual (backend saja; UI menyusul)
Route::get('/data-sources/status', [DataSourceController::class, 'status'])->name('data-sources.status');
Route::post('/data-sources/update', [DataSourceController::class, 'update'])
    ->middleware('throttle:6,1')
    ->name('data-sources.update');

Route::get('/update-news', [UpdateNewsController::class, 'index'])->name('update-news.index');
