<?php

use App\Http\Controllers\Admin\CupomController;
use App\Http\Controllers\Admin\EquipeController;
use App\Http\Controllers\Admin\ParceiroController;
use App\Http\Controllers\Admin\UploadController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Admin\WebhookController;
use Illuminate\Support\Facades\Route;

// Cupons
Route::middleware('admin.module:cupons')->prefix('cupons')->name('cupons.')->group(function () {
    Route::get('/', [CupomController::class, 'index'])->name('index');
    Route::post('/', [CupomController::class, 'store'])->name('store');
    Route::put('{cupom}', [CupomController::class, 'update'])->name('update');
    Route::post('{cupom}/toggle', [CupomController::class, 'toggle'])->name('toggle');
    Route::delete('{cupom}', [CupomController::class, 'destroy'])->name('destroy');
});

// Parceiros
Route::middleware('admin.module:parceiros')->prefix('parceiros')->name('parceiros.')->group(function () {
    Route::get('/', [ParceiroController::class, 'index'])->name('index');
    Route::post('/', [ParceiroController::class, 'store'])->name('store');
    Route::put('{parceiro}', [ParceiroController::class, 'update'])->name('update');
    Route::post('{parceiro}/toggle', [ParceiroController::class, 'toggle'])->name('toggle');
    Route::delete('{parceiro}', [ParceiroController::class, 'destroy'])->name('destroy');
});

// Webhooks
Route::middleware('admin.module:webhooks')->prefix('webhooks')->name('webhooks.')->group(function () {
    Route::get('/', [WebhookController::class, 'index'])->name('index');
    Route::put('/', [WebhookController::class, 'update'])->name('update');
});

// Upload
Route::middleware('admin.module:upload')->prefix('upload')->name('upload.')->group(function () {
    Route::get('/', [UploadController::class, 'index'])->name('index');
    Route::post('/', [UploadController::class, 'store'])->name('store');
    Route::delete('arquivo', [UploadController::class, 'destroyByPath'])->name('destroy-path');
    Route::delete('{upload}', [UploadController::class, 'destroy'])->name('destroy');
});

// Equipe & Cargos
Route::prefix('equipe')->name('equipe.')->group(function () {
    Route::middleware('admin.module:equipe')->group(function () {
        Route::get('/', [EquipeController::class, 'index'])->name('index');
        Route::post('/', [EquipeController::class, 'store'])->name('store');
        Route::put('{equipe}', [EquipeController::class, 'update'])->name('update');
        Route::delete('{equipe}', [EquipeController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('admin.module:equipe_manage')->prefix('cargos')->name('cargos.')->group(function () {
        Route::post('/', [EquipeController::class, 'storeCargo'])->name('store');
        Route::put('{cargo}', [EquipeController::class, 'updateCargo'])->name('update');
        Route::post('reorder', [EquipeController::class, 'reorderCargos'])->name('reorder');
        Route::delete('{cargo}', [EquipeController::class, 'destroyCargo'])->name('destroy');
    });
});

// Usuários
Route::middleware('admin.module:usuarios')->prefix('usuarios')->name('usuarios.')->group(function () {
    Route::get('/', [UsuarioController::class, 'index'])->name('index');
    Route::post('/', [UsuarioController::class, 'store'])->name('store');
    Route::put('{usuario}', [UsuarioController::class, 'update'])->name('update');
    Route::post('{usuario}/enviar-reset', [UsuarioController::class, 'enviarReset'])->name('enviar-reset');
    Route::delete('{usuario}', [UsuarioController::class, 'destroy'])->name('destroy');
});
