<?php

use App\Http\Controllers\Admin\ChaveController;
use App\Http\Controllers\Admin\ModpackController;
use App\Http\Controllers\Admin\NovidadeController;
use App\Http\Controllers\Admin\PedidoController;
use App\Http\Controllers\Admin\ServidorController;
use App\Http\Controllers\Admin\VipController;
use App\Http\Controllers\Admin\WikiController;
use Illuminate\Support\Facades\Route;

// Servidores
Route::middleware('admin.module:servidores')->prefix('servidores')->name('servidores.')->group(function () {
    Route::get('/', [ServidorController::class, 'index'])->name('index');
    Route::post('/', [ServidorController::class, 'store'])->name('store');
    Route::put('{servidor}', [ServidorController::class, 'update'])->name('update');
    Route::post('{servidor}/toggle', [ServidorController::class, 'toggle'])->name('toggle');
    Route::delete('{servidor}', [ServidorController::class, 'destroy'])->name('destroy');
});

// Modpacks & Versões
Route::middleware('admin.module:modpacks')->prefix('modpacks')->name('modpacks.')->group(function () {
    Route::get('/', [ModpackController::class, 'index'])->name('index');
    Route::post('/', [ModpackController::class, 'store'])->name('store');
    Route::put('{modpack}', [ModpackController::class, 'update'])->name('update');
    Route::post('{modpack}/toggle', [ModpackController::class, 'toggle'])->name('toggle');
    Route::delete('{modpack}', [ModpackController::class, 'destroy'])->name('destroy');

    Route::post('{modpack}/versoes', [ModpackController::class, 'storeVersao'])->name('versoes.store');
    Route::put('versoes/{versao}', [ModpackController::class, 'updateVersao'])->name('versoes.update');
    Route::post('versoes/{versao}/promover', [ModpackController::class, 'promoverVersao'])->name('versoes.promover');
    Route::delete('versoes/{versao}', [ModpackController::class, 'destroyVersao'])->name('versoes.destroy');
});

// Novidades
Route::middleware('admin.module:noticias')->prefix('noticias')->name('noticias.')->group(function () {
    Route::get('/', [NovidadeController::class, 'index'])->name('index');
    Route::post('/', [NovidadeController::class, 'store'])->name('store');
    Route::put('{novidade}', [NovidadeController::class, 'update'])->name('update');
    Route::delete('{novidade}', [NovidadeController::class, 'destroy'])->name('destroy');
});

// Wiki & Categorias
Route::prefix('wiki')->name('wiki.')->group(function () {
    Route::middleware('admin.module:wiki')->group(function () {
        Route::get('/', [WikiController::class, 'index'])->name('index');
        Route::post('/', [WikiController::class, 'store'])->name('store');
        Route::post('toggle-geral', [WikiController::class, 'toggleGeral'])->name('toggle-geral');
        Route::post('upload-image', [WikiController::class, 'uploadImage'])->name('upload-image');
        Route::put('{artigo}', [WikiController::class, 'update'])->name('update');
        Route::post('{artigo}/toggle', [WikiController::class, 'toggle'])->name('toggle');
        Route::delete('{artigo}', [WikiController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('admin.module:wiki_categorias')->prefix('categorias')->name('categorias.')->group(function () {
        Route::post('/', [WikiController::class, 'storeCategoria'])->name('store');
        Route::put('{categoria}', [WikiController::class, 'updateCategoria'])->name('update');
        Route::post('reorder', [WikiController::class, 'reorderCategorias'])->name('reorder');
        Route::delete('{categoria}', [WikiController::class, 'destroyCategoria'])->name('destroy');
    });
});

// Pedidos & Exportação
Route::middleware('admin.module:pedidos')->prefix('pedidos')->name('pedidos.')->group(function () {
    Route::get('/', [PedidoController::class, 'index'])->name('index');
    Route::get('exportar', [PedidoController::class, 'exportar'])->name('exportar');
});

// Pacotes VIP
Route::middleware('admin.module:vips')->prefix('vips')->name('vips.')->group(function () {
    Route::get('/', [VipController::class, 'index'])->name('index');
    Route::post('/', [VipController::class, 'store'])->name('store');
    Route::put('{vip}', [VipController::class, 'update'])->name('update');
    Route::post('{vip}/toggle', [VipController::class, 'toggle'])->name('toggle');
    Route::delete('{vip}', [VipController::class, 'destroy'])->name('destroy');
});

// Chaves & Categorias de Pacotes
Route::middleware('admin.module:chaves')->prefix('chaves')->name('chaves.')->group(function () {
    Route::get('/', [ChaveController::class, 'index'])->name('index');
    Route::post('/', [ChaveController::class, 'store'])->name('store');

    Route::prefix('categorias')->name('categorias.')->group(function () {
        Route::post('/', [ChaveController::class, 'storeCategoria'])->name('store');
        Route::put('{categoria}', [ChaveController::class, 'updateCategoria'])->name('update');
        Route::delete('{categoria}', [ChaveController::class, 'destroyCategoria'])->name('destroy');
    });

    Route::put('{chave}', [ChaveController::class, 'update'])->name('update');
    Route::post('{chave}/toggle', [ChaveController::class, 'toggle'])->name('toggle');
    Route::delete('{chave}', [ChaveController::class, 'destroy'])->name('destroy');
});
