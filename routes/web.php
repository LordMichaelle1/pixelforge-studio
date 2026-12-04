<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\CreditPurchaseController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome', ['markupBps' => (int) config('pixelforge.markup_bps')])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Fortify sends people to "dashboard" after login; the app's home is the Generate page.
    Route::redirect('dashboard', 'generate')->name('dashboard');

    Route::get('generate', [GenerationController::class, 'create'])->name('generations.create');
    Route::get('generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::post('generations', [GenerationController::class, 'store'])->name('generations.store');
    Route::post('generations/estimate', EstimateController::class)
        ->middleware('throttle:120,1')
        ->name('generations.estimate');

    Route::post('credits', [CreditPurchaseController::class, 'store'])->name('credits.store');

    Route::get('admin/report', ReportController::class)
        ->middleware('can:view-admin-report')
        ->name('admin.report');
});

require __DIR__.'/settings.php';
