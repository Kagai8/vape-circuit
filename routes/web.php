<?php

use App\Http\Controllers\Account\AddressController as AccountAddressController;
use App\Http\Controllers\Account\OrderController as AccountOrderController;
use App\Http\Controllers\Account\PasswordController as AccountPasswordController;
use App\Http\Controllers\Account\ProfileController as AccountProfileController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AttributeController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\Content\HomepageController as AdminHomepageController;
use App\Http\Controllers\Admin\Content\LinkController as AdminLinkController;
use App\Http\Controllers\Admin\Content\PageController as AdminPageController;
use App\Http\Controllers\Admin\Content\SiteController as AdminSiteController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\EnquiryController as AdminEnquiryController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\OperationsController as AdminOperationsController;
use App\Http\Controllers\Admin\ExportController as AdminExportController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\ProductBulkController as AdminProductBulkController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SmsController;
use App\Http\Controllers\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Admin\StockController;
use App\Http\Controllers\Admin\SystemController as AdminSystemController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TrackingController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/shop', [ShopController::class, 'index'])->name('shop');
Route::get('/shop/{category}', [ShopController::class, 'category'])->name('shop.category');
Route::get('/shop/{parent}/{child}', [ShopController::class, 'subcategory'])->name('shop.subcategory');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/media/{path}', MediaController::class)->where('path', '.*')->name('media');
Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');
Route::get('/pages/{slug}', [PageController::class, 'show'])->name('pages.show');
Route::get('/sitemap', [SitemapController::class, 'page'])->name('sitemap.page');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/track', [TrackingController::class, 'index'])->middleware('throttle:30,1')->name('track');
Route::get('/locations/search', [LocationController::class, 'search'])->middleware('throttle:60,1')->name('locations.search');
Route::get('/locations/reverse', [LocationController::class, 'reverse'])->middleware('throttle:60,1')->name('locations.reverse');
Route::get('/robots.txt', RobotsController::class)->name('robots');

Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart', [CartController::class, 'store'])->middleware('throttle:60,1')->name('cart.store');
Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->middleware('throttle:60,1')->name('cart.items.update');
Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->middleware('throttle:60,1')->name('cart.items.destroy');
Route::delete('/cart', [CartController::class, 'clear'])->middleware('throttle:30,1')->name('cart.clear');

Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
Route::post('/checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:30,1')->name('checkout.quote');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:20,1')->name('checkout.store');
Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
Route::post('/orders/{order}/pay', [PaymentController::class, 'pay'])->middleware('throttle:20,1')->name('orders.pay');
Route::get('/payments/callback/{provider}', [PaymentController::class, 'callback'])->name('payments.callback');
Route::post('/payments/webhook/{provider}', [PaymentController::class, 'webhook'])->name('payments.webhook');
Route::get('/payments/fake/checkout/{reference}', [PaymentController::class, 'fakeCheckout'])->name('payments.fake.checkout');
Route::post('/payments/fake/checkout/{reference}', [PaymentController::class, 'fakeCheckoutSubmit'])->middleware('throttle:30,1')->name('payments.fake.checkout.submit');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/account', AccountController::class)->name('account');
    Route::get('/account/profile', [AccountProfileController::class, 'edit'])->name('account.profile.edit');
    Route::patch('/account/profile', [AccountProfileController::class, 'update'])->name('account.profile.update');
    Route::put('/account/password', [AccountPasswordController::class, 'update'])->name('account.password.update');

    Route::get('/account/orders', [AccountOrderController::class, 'index'])->name('account.orders.index');
    Route::get('/account/orders/{order}', [AccountOrderController::class, 'show'])->name('account.orders.show');
    Route::get('/account/orders/{order}/invoice', [AccountOrderController::class, 'invoice'])->name('account.orders.invoice');

    Route::get('/account/addresses', [AccountAddressController::class, 'index'])->name('account.addresses.index');
    Route::get('/account/addresses/create', [AccountAddressController::class, 'create'])->name('account.addresses.create');
    Route::post('/account/addresses', [AccountAddressController::class, 'store'])->name('account.addresses.store');
    Route::get('/account/addresses/{address}/edit', [AccountAddressController::class, 'edit'])->name('account.addresses.edit');
    Route::put('/account/addresses/{address}', [AccountAddressController::class, 'update'])->name('account.addresses.update');
    Route::post('/account/addresses/{address}/default', [AccountAddressController::class, 'setDefault'])->name('account.addresses.default');
    Route::delete('/account/addresses/{address}', [AccountAddressController::class, 'destroy'])->name('account.addresses.destroy');
});

Route::middleware(['auth', 'verified', 'role:admin|staff'])->group(function (): void {
    Route::get('/admin', AdminController::class)->name('admin.dashboard');

    Route::prefix('admin')->name('admin.')->middleware('audit.admin')->group(function (): void {
        Route::middleware('permission:orders.manage')->group(function (): void {
            Route::get('/orders/create', [AdminOrderController::class, 'create'])->name('orders.create');
            Route::post('/orders', [AdminOrderController::class, 'store'])->name('orders.store');
            Route::post('/orders/bulk', [AdminOrderController::class, 'bulk'])->name('orders.bulk');
            Route::post('/orders/{order}/notes', [AdminOrderController::class, 'storeNote'])->name('orders.notes.store');
            Route::post('/orders/{order}/cancel', [AdminOrderController::class, 'cancel'])->name('orders.cancel');
            Route::patch('/orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status');
            Route::post('/orders/{order}/refund', [AdminOrderController::class, 'refund'])->name('orders.refund');
            Route::post('/orders/{order}/manual-payment', [AdminOrderController::class, 'recordManualPayment'])->name('orders.manual-payment');
            Route::post('/orders/{order}/link-customer', [AdminOrderController::class, 'linkCustomer'])->name('orders.link-customer');
            Route::post('/orders/{order}/resend-receipt', [AdminOrderController::class, 'resendReceipt'])->name('orders.resend-receipt');
            Route::post('/orders/{order}/resend-status', [AdminOrderController::class, 'resendStatus'])->name('orders.resend-status');
        });

        Route::middleware('permission:orders.view')->group(function (): void {
            Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
            Route::get('/orders/{order}/packing-slip', [AdminOrderController::class, 'packingSlip'])->name('orders.packing-slip');
        });

        Route::middleware('permission:customers.view')->group(function (): void {
            Route::get('/customers', [AdminCustomerController::class, 'index'])->name('customers.index');
            Route::get('/customers/{customer}', [AdminCustomerController::class, 'show'])->name('customers.show');
        });

        Route::middleware('permission:customers.manage')->group(function (): void {
            Route::post('/customers/bulk/sms', [AdminCustomerController::class, 'bulkSms'])->name('customers.bulk-sms');
            Route::post('/customers/bulk/email', [AdminCustomerController::class, 'bulkEmail'])->name('customers.bulk-email');
            Route::post('/customers/{customer}/notes', [AdminCustomerController::class, 'storeNote'])->name('customers.notes.store');
            Route::post('/customers/{customer}/resend-receipt', [AdminCustomerController::class, 'resendReceipt'])->name('customers.resend-receipt');
        });

        Route::middleware('permission:products.view')->group(function (): void {
            Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
            Route::get('/products/{product}/preview', [ProductController::class, 'preview'])->name('products.preview');
        });

        Route::middleware('permission:products.manage')->group(function (): void {
            Route::get('/products/bulk', [AdminProductBulkController::class, 'edit'])->name('products.bulk.edit');
            Route::put('/products/bulk', [AdminProductBulkController::class, 'update'])->name('products.bulk.update');
            Route::get('/products/create', [AdminProductController::class, 'create'])->name('products.create');
            Route::post('/products', [AdminProductController::class, 'store'])->name('products.store');
            Route::get('/products/{product}/edit', [AdminProductController::class, 'edit'])->name('products.edit');
            Route::put('/products/{product}', [AdminProductController::class, 'update'])->name('products.update');
            Route::delete('/products/{product}', [AdminProductController::class, 'destroy'])->name('products.destroy');

            Route::post('/products/{product}/images', [ProductImageController::class, 'store'])->name('products.images.store');
            Route::patch('/products/{product}/images/{image}', [ProductImageController::class, 'update'])->name('products.images.update');
            Route::post('/products/{product}/images/{image}/primary', [ProductImageController::class, 'primary'])->name('products.images.primary');
            Route::post('/products/{product}/images/{image}/move', [ProductImageController::class, 'move'])->name('products.images.move');
            Route::delete('/products/{product}/images/{image}', [ProductImageController::class, 'destroy'])->name('products.images.destroy');
        });

        Route::middleware('permission:stock.adjust')->group(function (): void {
            Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
            Route::post('/variants/{variant}/stock', [StockController::class, 'adjust'])->name('variants.stock.adjust');
        });

        Route::middleware('permission:reports.view')->group(function (): void {
            Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
        });

        Route::get('/exports/{table}', [AdminExportController::class, 'export'])->name('exports.table');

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

        Route::middleware('permission:settings.manage')->group(function (): void {
            Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

            Route::get('/sms', [SmsController::class, 'index'])->name('sms.index');
            Route::post('/sms/test', [SmsController::class, 'sendTest'])->name('sms.test');
            Route::post('/sms/campaigns', [SmsController::class, 'store'])->name('sms.store');
            Route::get('/sms/campaigns/{campaign}', [SmsController::class, 'show'])->name('sms.show');
            Route::post('/sms/campaigns/{campaign}/retry', [SmsController::class, 'retry'])->name('sms.retry');
            Route::post('/sms/templates', [SmsController::class, 'storeTemplate'])->name('sms.templates.store');
            Route::delete('/sms/templates/{template}', [SmsController::class, 'destroyTemplate'])->name('sms.templates.destroy');
            Route::post('/sms/opt-outs', [SmsController::class, 'storeOptOut'])->name('sms.opt-outs.store');
            Route::delete('/sms/opt-outs/{optOut}', [SmsController::class, 'destroyOptOut'])->name('sms.opt-outs.destroy');

            Route::post('/setup/test-email', [AdminSystemController::class, 'sendTestEmail'])->name('setup.test-email');

            Route::get('/operations', [AdminOperationsController::class, 'index'])->name('operations.index');
            Route::post('/operations/failed-jobs/{uuid}/retry', [AdminOperationsController::class, 'retryFailedJob'])->name('operations.failed-jobs.retry');
            Route::delete('/operations/failed-jobs/{uuid}', [AdminOperationsController::class, 'destroyFailedJob'])->name('operations.failed-jobs.destroy');
        });

        Route::middleware('permission:audit.view')->group(function (): void {
            Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');
        });

        Route::middleware('permission:content.manage')->prefix('content')->name('content.')->group(function (): void {
            Route::get('/pages', [AdminPageController::class, 'index'])->name('pages.index');
            Route::get('/pages/create', [AdminPageController::class, 'create'])->name('pages.create');
            Route::post('/pages', [AdminPageController::class, 'store'])->name('pages.store');
            Route::get('/pages/{page}/edit', [AdminPageController::class, 'edit'])->name('pages.edit');
            Route::get('/pages/{page}/preview', [AdminPageController::class, 'preview'])->name('pages.preview');
            Route::put('/pages/{page}', [AdminPageController::class, 'update'])->name('pages.update');
            Route::delete('/pages/{page}', [AdminPageController::class, 'destroy'])->name('pages.destroy');

            Route::get('/homepage', [AdminHomepageController::class, 'index'])->name('homepage.index');
            Route::get('/homepage/preview', [HomeController::class, 'preview'])->name('homepage.preview');
            Route::post('/homepage/sections', [AdminHomepageController::class, 'storeSection'])->name('homepage.sections.store');
            Route::put('/homepage/sections/{section}', [AdminHomepageController::class, 'updateSection'])->name('homepage.sections.update');
            Route::delete('/homepage/sections/{section}', [AdminHomepageController::class, 'destroySection'])->name('homepage.sections.destroy');
            Route::post('/homepage/sections/{section}/move', [AdminHomepageController::class, 'moveSection'])->name('homepage.sections.move');
            Route::post('/homepage/sections/{section}/items', [AdminHomepageController::class, 'storeItem'])->name('homepage.items.store');
            Route::put('/homepage/items/{item}', [AdminHomepageController::class, 'updateItem'])->name('homepage.items.update');
            Route::delete('/homepage/items/{item}', [AdminHomepageController::class, 'destroyItem'])->name('homepage.items.destroy');
            Route::post('/homepage/items/{item}/move', [AdminHomepageController::class, 'moveItem'])->name('homepage.items.move');

            Route::get('/links', [AdminLinkController::class, 'index'])->name('links.index');

            Route::get('/navigation', [AdminSiteController::class, 'navigation'])->name('navigation');
            Route::put('/navigation', [AdminSiteController::class, 'updateNavigation'])->name('navigation.update');
            Route::get('/seo', [AdminSiteController::class, 'seo'])->name('seo');
            Route::put('/seo', [AdminSiteController::class, 'updateSeo'])->name('seo.update');
        });

        Route::middleware('permission:enquiries.view')->group(function (): void {
            Route::get('/enquiries', [AdminEnquiryController::class, 'index'])->name('enquiries.index');
            Route::get('/enquiries/{enquiry}', [AdminEnquiryController::class, 'show'])->name('enquiries.show');
        });

        Route::middleware('permission:enquiries.manage')->group(function (): void {
            Route::post('/enquiries/{enquiry}/reply', [AdminEnquiryController::class, 'reply'])->name('enquiries.reply');
            Route::patch('/enquiries/{enquiry}/status', [AdminEnquiryController::class, 'updateStatus'])->name('enquiries.status');
        });

        Route::middleware('permission:staff.manage')->group(function (): void {
            Route::get('/staff', [AdminStaffController::class, 'index'])->name('staff.index');
            Route::get('/staff/create', [AdminStaffController::class, 'create'])->name('staff.create');
            Route::post('/staff', [AdminStaffController::class, 'store'])->name('staff.store');
            Route::get('/staff/{user}/edit', [AdminStaffController::class, 'edit'])->name('staff.edit');
            Route::put('/staff/{user}', [AdminStaffController::class, 'update'])->name('staff.update');
        });
    });
});
