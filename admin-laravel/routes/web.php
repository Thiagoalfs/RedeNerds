<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ContaController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmailController;
use App\Http\Controllers\Admin\LogController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request) => $request->user()
    ? redirect($request->user()->paginaInicial())
    : to_route('admin.login'))->name('home');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->name('login.store');
    Route::get('forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('password.update');

    Route::middleware('admin.module')->group(function () {
        Route::get('/', fn (Request $request) => redirect($request->user()->paginaInicial()))->name('index');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');

        Route::get('dashboard', [DashboardController::class, 'index'])
            ->middleware('admin.module:dashboard')
            ->name('dashboard');

        Route::get('email', [EmailController::class, 'index'])
            ->middleware('admin.module:email')
            ->name('email.index');

        Route::get('email/snappymail_theme.css', [EmailController::class, 'themeCss'])
            ->middleware('admin.module:email')
            ->name('email.theme');

        Route::get('logs', [LogController::class, 'index'])
            ->middleware('admin.module:logs')
            ->name('logs.index');

        Route::post('conta/password', [ContaController::class, 'updatePassword'])
            ->middleware('admin.module:conta')
            ->name('conta.password');

        require __DIR__.'/admin_crud.php';
        require __DIR__.'/admin_rich.php';
    });
});
