<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FindingController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\TargetController;
use Illuminate\Support\Facades\Route;

// --- Auth ----------------------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // Rate-limit the login POST (rule 5).
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // Invite-code registration (only reachable when an invite code is set).
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Keep crawlers out — advertise nothing to Google and friends.
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /\n", 200)
    ->header('Content-Type', 'text/plain'));

// --- App (authenticated) -------------------------------------------------
Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/monitors', [MonitorController::class, 'index'])->name('monitors.index');

    Route::get('/targets', [TargetController::class, 'index'])->name('targets.index');
    Route::get('/targets/create', [TargetController::class, 'create'])->name('targets.create');
    Route::post('/targets', [TargetController::class, 'store'])->name('targets.store');
    Route::get('/targets/{target}/edit', [TargetController::class, 'edit'])->name('targets.edit');
    Route::put('/targets/{target}', [TargetController::class, 'update'])->name('targets.update');
    Route::delete('/targets/{target}', [TargetController::class, 'destroy'])->name('targets.destroy');

    // Launching a scan mutates state — throttle and keep it POST (rule 5).
    Route::post('/targets/{target}/scan', [TargetController::class, 'scan'])
        ->name('targets.scan')
        ->middleware('throttle:30,1');

    Route::get('/targets/{target}/scans', [ScanController::class, 'index'])->name('scans.index');
    Route::get('/scans/{scan}', [ScanController::class, 'show'])->name('scans.show');

    // Triage a finding (open / resolved / ignored / false positive).
    Route::post('/findings/{finding}/status', [FindingController::class, 'updateStatus'])
        ->name('findings.status')->middleware('throttle:60,1');

    // Admin: manage user accounts.
    Route::get('/admin/users', [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('admin.users.index');
    Route::patch('/admin/users/{user}/role', [\App\Http\Controllers\Admin\UserController::class, 'updateRole'])->name('admin.users.role');
    Route::delete('/admin/users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'destroy'])->name('admin.users.destroy');
});
