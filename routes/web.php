<?php

use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\BackupController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(function () {
    Route::get('csrf', fn () => response()->json(['csrf_token' => csrf_token()]));
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::middleware(['auth', 'active', 'auth.session'])->group(function () {
        Route::get('backups', [BackupController::class, 'index']);
        Route::post('backups', [BackupController::class, 'store'])->middleware('throttle:6,1');
        Route::post('backup-destination/connect', [BackupController::class, 'connect'])->middleware('throttle:6,1');
        Route::delete('backup-destination', [BackupController::class, 'disconnect']);
        Route::get('backups/{backup}', [BackupController::class, 'show'])->whereNumber('backup');
        Route::post('backups/{backup}/retry', [BackupController::class, 'retry'])->whereNumber('backup')->middleware('throttle:6,1');
        Route::post('backups/{backup}/pause', [BackupController::class, 'pause'])->whereNumber('backup')->middleware('throttle:6,1');
        Route::post('backups/{backup}/resume', [BackupController::class, 'resume'])->whereNumber('backup')->middleware('throttle:6,1');
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::put('profile', [AuthController::class, 'profile']);
        Route::post('profile/avatar', [AuthController::class, 'avatar']);
        Route::delete('profile/avatar', [AuthController::class, 'destroyAvatar']);
        Route::get('lookups', [ManagementController::class, 'lookups']);
        Route::get('menu', [MenuController::class, 'visible']);
        Route::get('menus', [MenuController::class, 'index']);
        Route::put('features/{permission}', [MenuController::class, 'updateFeature']);
        Route::post('menus/reorder', [MenuController::class, 'reorder']);
        Route::put('menus/categories/{id}', [MenuController::class, 'updateCategoryRoles'])->whereNumber('id');
        Route::put('menus/{id}', [MenuController::class, 'update'])->whereNumber('id');
        Route::delete('menus/{id}', [MenuController::class, 'destroy'])->whereNumber('id');
        Route::get('dashboard', DashboardController::class);
        Route::get('archives', [ArchiveController::class, 'index']);
        Route::get('archives/search', [ArchiveController::class, 'search'])->middleware('throttle:30,1');
        Route::get('archives/categories', [ArchiveController::class, 'categories']);
        Route::get('archives/categories/{id}/types', [ArchiveController::class, 'categoryTypes'])->whereNumber('id');
        Route::post('archives', [ArchiveController::class, 'store']);
        Route::get('archives/{id}', [ArchiveController::class, 'show'])->whereNumber('id');
        Route::put('archives/{id}', [ArchiveController::class, 'update'])->whereNumber('id');
        Route::delete('archives/{id}', [ArchiveController::class, 'destroy'])->whereNumber('id');
        Route::get('audit', [ManagementController::class, 'audit']);
        Route::get('manage/{resource}', [ManagementController::class, 'index']);
        Route::post('manage/{resource}', [ManagementController::class, 'save']);
        Route::put('manage/{resource}/{id}', [ManagementController::class, 'save'])->whereNumber('id');
    });
});
Route::any('api/{path?}', fn () => response()->json(['message' => 'Endpoint tidak ditemukan.'], 404))->where('path', '.*');
Route::get('avatar/{id}', [AuthController::class, 'showAvatar'])->whereNumber('id')->middleware(['auth', 'active', 'auth.session']);
Route::get('/juknis', function () {
    $file = resource_path('documents/juknis-mustirapi.pdf');
    abort_unless(is_file($file), 404);

    return response()->file($file, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="Juknis-Mustirapi.pdf"',
        'Cache-Control' => 'private, no-store',
    ]);
})->middleware(['auth', 'active', 'auth.session'])->name('juknis');
Route::get('files/{id}/{mode}', [ArchiveController::class, 'file'])->whereNumber('id')->middleware(['auth', 'active', 'auth.session']);
Route::get('/backup/google/callback', [BackupController::class, 'callback'])->middleware(['auth', 'active', 'auth.session']);
Route::get('/manajemen/cadangan', function (\Illuminate\Http\Request $r) {
    abort_unless($r->user()->role === 'Admin' && $r->user()->permits('backup.manage'), 403);
    return view('spa');
})->middleware(['auth', 'active', 'auth.session']);
Route::view('/', 'spa');
Route::view('/login', 'spa')->name('login');
Route::view('/dashboard', 'spa');
Route::view('/arsip', 'spa');
Route::view('/arsip/tambah', 'spa');
Route::view('/arsip/klasifikasi/{id}', 'spa')->whereNumber('id');
Route::view('/arsip/{id}', 'spa')->whereNumber('id');
Route::view('/arsip/{id}/edit', 'spa')->whereNumber('id');
Route::view('/manajemen/{section}', 'spa')->whereIn('section', ['pengguna', 'kategori', 'jenis', 'metadata', 'isian', 'menu']);
Route::view('/aktivitas', 'spa');
Route::view('/profil', 'spa');
Route::fallback(fn () => response()->view('spa',[],404));
