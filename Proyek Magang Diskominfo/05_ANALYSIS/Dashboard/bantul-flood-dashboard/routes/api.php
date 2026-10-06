<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Prefix "/api" ditambahkan otomatis oleh bootstrap/app.php -> endpoint: /api/dashboard
Route::get('/dashboard', [DashboardController::class, 'data'])->name('dashboard.data');
