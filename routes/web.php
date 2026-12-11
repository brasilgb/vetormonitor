<?php

use App\Http\Controllers\MonitorController;
use App\Http\Middleware\EnsureInternalMonitorAccess;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    abort_unless(auth()->user()->is_internal, 403);

    return redirect()->route('monitor.overview');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', 'monitor')->name('dashboard');
    Route::middleware(EnsureInternalMonitorAccess::class)->prefix('monitor')->name('monitor.')->group(function () {
        Route::get('/', [MonitorController::class, 'overview'])->name('overview');
        Route::get('products', [MonitorController::class, 'products'])->name('products');
        Route::get('products/{product:slug}', [MonitorController::class, 'product'])->name('product');
        Route::get('products/{product:slug}/tenants/{tenant}', [MonitorController::class, 'tenant'])->scopeBindings()->name('tenant');
        Route::get('infrastructure', [MonitorController::class, 'infrastructure'])->name('infrastructure');
        Route::get('alerts', [MonitorController::class, 'alerts'])->name('alerts');
        Route::post('products/{product:slug}/simulate', [MonitorController::class, 'simulate'])->name('simulate');
    });
});

require __DIR__.'/settings.php';
