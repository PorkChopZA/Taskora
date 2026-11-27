<?php

use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\ClientSuspensionController;
use App\Http\Controllers\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Sign-in is the front page (ADR-2).
Route::middleware('guest')->group(function () {
    Route::get('/', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

// Platform administration (plan Phase 1): platform administrators only (ADR-6).
Route::middleware(['auth', 'can:manage-clients'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('clients', ClientController::class)->except(['show', 'destroy'])->whereUuid('client');
    Route::post('/clients/{client}/suspension', [ClientSuspensionController::class, 'store'])->whereUuid('client')->name('clients.suspension.store');
    Route::delete('/clients/{client}/suspension', [ClientSuspensionController::class, 'destroy'])->whereUuid('client')->name('clients.suspension.destroy');
});
