<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\AutoCompleteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RootController;
use App\Http\Controllers\ServerAddonController;
use App\Http\Controllers\ServerAddonTrashController;
use App\Http\Controllers\ServerBackupController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\ServerMessageController;
use App\Http\Controllers\ServerRestoreController;
use App\Http\Controllers\ServerSettingsController;
use App\Http\Controllers\ServerUpgradeController;
use App\Http\Controllers\ServerWorldAddonController;
use App\Http\Controllers\ServerWorldController;
use App\Http\Controllers\ServerWorldImportController;
use App\Http\Controllers\ServerWorldTrashController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserTrashController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RootController::class, 'show'])->name('root');
Route::get('/server', [ServerController::class, 'show'])->name('server.show');
Route::get('/about', [AboutController::class, 'show'])->name('about.show');
Route::put('/language', [LanguageController::class, 'update'])->name('language.update');
Route::get('/sitemap.xml', [SitemapController::class, 'show'])->name('sitemap.show');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard.show');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // In the web group, as it needs the session of the user, but under /api
    Route::get('/api/autocomplete/{model}', [AutoCompleteController::class, 'index'])->name('autocomplete.index');

    Route::prefix('admin')
        ->middleware('role:admin')
        ->group(function () {
            Route::resource('users', UserController::class);
            Route::resource('players', PlayerController::class)->only(['index', 'update']);
            Route::get('logs', [LogController::class, 'show'])->name('logs.show');
            Route::delete('logs', [LogController::class, 'destroy'])->name('logs.destroy');
            Route::post('server/upgrades', [ServerUpgradeController::class, 'store'])->name('server-upgrades.store');
            Route::put('server/world', [ServerWorldController::class, 'update'])->name('server-world.update');
            Route::post('server/worlds', [ServerWorldController::class, 'store'])->name('server-worlds.store');
            Route::delete('server/worlds', [ServerWorldController::class, 'destroy'])->name('server-worlds.destroy');
            Route::post('server/world-imports', [ServerWorldImportController::class, 'store'])->name('server-world-imports.store');
            Route::put('server/world-trash', [ServerWorldTrashController::class, 'update'])->name('server-world-trash.update');
            Route::put('server/world-addons', [ServerWorldAddonController::class, 'update'])->name('server-world-addons.update');
            Route::post('server/addons', [ServerAddonController::class, 'store'])->name('server-addons.store');
            Route::delete('server/addons', [ServerAddonController::class, 'destroy'])->name('server-addons.destroy');
            Route::put('server/addon-trash', [ServerAddonTrashController::class, 'update'])->name('server-addon-trash.update');
            Route::put('server/settings', [ServerSettingsController::class, 'update'])->name('server-settings.update');
            Route::post('server/backups', [ServerBackupController::class, 'store'])->name('server-backups.store');
            Route::post('server/restores', [ServerRestoreController::class, 'store'])->name('server-restores.store');
            Route::post('server/messages', [ServerMessageController::class, 'store'])->name('server-messages.store');
            Route::put('users/{user}/restore', [UserTrashController::class, 'update'])->withTrashed()->name('users.restore');
            Route::delete('users/{user}/force', [UserTrashController::class, 'destroy'])->withTrashed()->name('users.force-delete');
        });
});

require __DIR__.'/auth.php';
