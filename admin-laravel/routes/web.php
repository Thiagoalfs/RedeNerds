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

        Route::prefix('email')
            ->name('email.')
            ->middleware('admin.module:email')
            ->group(function () {
                Route::get('/', [EmailController::class, 'index'])->name('index');
                Route::post('/conectar', [EmailController::class, 'connect'])->name('connect');
                Route::post('/desconectar', [EmailController::class, 'disconnect'])->name('disconnect');
                Route::get('/mensagens', [EmailController::class, 'messages'])->name('messages');
                Route::get('/mensagens/{uid}', [EmailController::class, 'show'])
                    ->whereNumber('uid')
                    ->name('show');
                Route::get('/mensagens/{uid}/anexos/{part}', [EmailController::class, 'downloadAttachment'])
                    ->whereNumber('uid')
                    ->where('part', '[0-9]+(\.[0-9]+)*')
                    ->name('attachment');
                Route::post('/enviar', [EmailController::class, 'send'])->name('send');
                Route::post('/mensagens/{uid}/flag', [EmailController::class, 'toggleFlag'])
                    ->whereNumber('uid')
                    ->name('flag');
                Route::post('/mensagens/{uid}/mover', [EmailController::class, 'move'])
                    ->whereNumber('uid')
                    ->name('move');
                Route::post('/mensagens/{uid}/excluir', [EmailController::class, 'destroy'])
                    ->whereNumber('uid')
                    ->name('destroy');
                Route::post('/configuracoes', [EmailController::class, 'updateSettings'])->name('settings');
            });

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
