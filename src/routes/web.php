<?php

use Illuminate\Support\Facades\Route;
use Turmite\Bagisto\Http\CheckoutController;
use Turmite\Bagisto\Http\IpnController;

Route::middleware(['web', 'shop'])->prefix('turmite')->controller(CheckoutController::class)->group(function (): void {
    Route::get('redirect', 'redirect')->name('turmite.redirect');
    Route::get('success/{order}/{key}', 'success')->name('turmite.success');
    Route::get('cancel/{order}/{key}', 'cancel')->name('turmite.cancel');
});

// A route outside the web group has no session, no CSRF check and no login.
Route::post('turmite/ipn', IpnController::class)->name('turmite.ipn');
