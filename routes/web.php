<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AttributeController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\StockController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/shop', [ShopController::class, 'index'])->name('shop');
Route::get('/shop/{category}', [ShopController::class, 'category'])->name('shop.category');
Route::get('/shop/{parent}/{child}', [ShopController::class, 'subcategory'])->name('shop.subcategory');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/media/{path}', MediaController::class)->where('path', '.*')->name('media');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/account', AccountController::class)->name('account');
});

Route::middleware(['auth', 'verified', 'role:admin|staff'])->group(function (): void {
    Route::get('/admin', AdminController::class)->name('admin.dashboard');

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::middleware('permission:products.view')->group(function (): void {
            Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
        });

        Route::middleware('permission:products.manage')->group(function (): void {
            Route::get('/products/create', [AdminProductController::class, 'create'])->name('products.create');
            Route::post('/products', [AdminProductController::class, 'store'])->name('products.store');
            Route::get('/products/{product}/edit', [AdminProductController::class, 'edit'])->name('products.edit');
            Route::put('/products/{product}', [AdminProductController::class, 'update'])->name('products.update');

            Route::post('/products/{product}/images', [ProductImageController::class, 'store'])->name('products.images.store');
            Route::patch('/products/{product}/images/{image}', [ProductImageController::class, 'update'])->name('products.images.update');
            Route::post('/products/{product}/images/{image}/primary', [ProductImageController::class, 'primary'])->name('products.images.primary');
            Route::post('/products/{product}/images/{image}/move', [ProductImageController::class, 'move'])->name('products.images.move');
            Route::delete('/products/{product}/images/{image}', [ProductImageController::class, 'destroy'])->name('products.images.destroy');
        });

        Route::middleware('permission:stock.adjust')->group(function (): void {
            Route::post('/variants/{variant}/stock', [StockController::class, 'adjust'])->name('variants.stock.adjust');
        });

        Route::middleware('permission:categories.view')->group(function (): void {
            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        });

        Route::middleware('permission:categories.manage')->group(function (): void {
            Route::get('/categories/create', [CategoryController::class, 'create'])->name('categories.create');
            Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
            Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::post('/categories/{category}/move', [CategoryController::class, 'move'])->name('categories.move');
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        });

        Route::middleware('permission:products.view')->group(function (): void {
            Route::get('/attributes', [AttributeController::class, 'index'])->name('attributes.index');
        });

        Route::middleware('permission:products.manage')->group(function (): void {
            Route::get('/attributes/create', [AttributeController::class, 'create'])->name('attributes.create');
            Route::post('/attributes', [AttributeController::class, 'store'])->name('attributes.store');
            Route::get('/attributes/{attribute}/edit', [AttributeController::class, 'edit'])->name('attributes.edit');
            Route::put('/attributes/{attribute}', [AttributeController::class, 'update'])->name('attributes.update');
            Route::delete('/attributes/{attribute}', [AttributeController::class, 'destroy'])->name('attributes.destroy');
        });

        Route::middleware('permission:products.import')->group(function (): void {
            Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
            Route::get('/imports/template', [ImportController::class, 'template'])->name('imports.template');
            Route::post('/imports/preview', [ImportController::class, 'preview'])->name('imports.preview');
            Route::post('/imports/{import}/run', [ImportController::class, 'run'])->name('imports.run');
            Route::get('/imports/{import}/errors', [ImportController::class, 'errors'])->name('imports.errors');
        });
    });
});
