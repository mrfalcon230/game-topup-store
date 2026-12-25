<?php

use App\Http\Controllers\Install\InstallController;
use App\Http\Middleware\InstallerGate;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The installer
|--------------------------------------------------------------------------
|
| Registered outside the "web" group for the first screen on purpose: a fresh
| copy has no APP_KEY yet, and the session cookie middleware would refuse to
| run before the key exists. The requirements page needs no session at all.
|
| Every screen after it is a normal web request with a session and a CSRF
| token, and every one of them is behind the gate that closes the door once
| storage/app/installed.lock is on disk.
|
*/

Route::middleware(InstallerGate::class)->prefix('install')->name('install.')->group(function (): void {
    Route::get('/', [InstallController::class, 'requirements'])->name('requirements');

    Route::middleware('web')->group(function (): void {
        Route::get('database', [InstallController::class, 'database'])->name('database');
        Route::post('database', [InstallController::class, 'databaseSave'])->name('database.save');
        Route::post('database/test', [InstallController::class, 'databaseTest'])->name('database.test');

        Route::get('env', [InstallController::class, 'env'])->name('env');

        Route::get('migrate', [InstallController::class, 'migrate'])->name('migrate');
        Route::post('migrate', [InstallController::class, 'migrateRun'])->name('migrate.run');

        Route::get('admin', [InstallController::class, 'admin'])->name('admin');
        Route::post('admin', [InstallController::class, 'adminSave'])->name('admin.save');

        Route::get('store', [InstallController::class, 'store'])->name('store');
        Route::post('store', [InstallController::class, 'storeSave'])->name('store.save');

        Route::get('done', [InstallController::class, 'done'])->name('done');
    });
});
