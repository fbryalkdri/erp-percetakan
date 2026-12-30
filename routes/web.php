<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DesignReviewController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\RentalController;
use App\Http\Controllers\ScheduleController;
use App\Http\Middleware\EnforceIdleSession;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->controller(AuthenticatedSessionController::class)->group(function (): void {
    Route::get('/login', 'create')->name('login');
    Route::post('/login', 'store')->name('login.store');
});

Route::middleware('signed')->controller(DesignReviewController::class)->group(function (): void {
    Route::get('/acc/{order}/{revision}', 'show')->name('design.review');
    Route::post('/acc/{order}/{revision}/unlock', 'unlock')->middleware('throttle:8,1')->name('design.unlock');
    Route::post('/acc/{order}/{revision}', 'respond')->middleware('throttle:15,1')->name('design.respond');
    Route::get('/acc/{order}/{revision}/file', 'preview')->name('design.preview');
    Route::get('/acc/{order}/{revision}/signature', 'previewSignature')->name('design.signature');
});

Route::middleware(['auth', 'auth.session', EnforceIdleSession::class])->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/workspace/updates', [DashboardController::class, 'updates'])->name('workspace.updates');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::post('/session/activity', fn () => response()->noContent())->name('session.activity');

    Route::patch('/orders/{order}/production', [ProductionController::class, 'update'])->name('orders.production');
    Route::put('/orders/{order}/costs', [ProductionController::class, 'costs'])->name('orders.costs');
    Route::post('/orders/{order}/design-review', [DesignReviewController::class, 'store'])->name('orders.design.store');
    Route::get('/orders/{order}/approved-design', [DesignReviewController::class, 'approved'])->name('orders.design.approved');
    Route::get('/orders/{order}/design-review/share', [DesignReviewController::class, 'share'])->name('orders.design.share');
    Route::patch('/orders/{order}/design-review/renew', [DesignReviewController::class, 'renew'])->name('orders.design.renew');
    Route::get('/orders/{order}/approved-signature', [DesignReviewController::class, 'signature'])->name('orders.design.signature');

    Route::controller(OrderController::class)->group(function (): void {
        Route::get('/orders/conflicts', 'conflicts')->name('orders.conflicts');
        Route::resource('orders', OrderController::class);
        Route::patch('/orders/{order}/stage', 'stage')->name('orders.stage');
    });

    Route::controller(InvoiceController::class)->group(function (): void {
        Route::get('/orders/{order}/invoice', 'show')->name('orders.invoice');
        Route::post('/orders/{order}/invoice/attachment', 'uploadInvoiceAttachment')->name('orders.invoice.attachment.store');
        Route::get('/orders/{order}/invoice/attachment', 'invoiceAttachment')->name('orders.invoice.attachment.show');
        Route::post('/orders/{order}/payments', 'payment')->name('orders.payments.store');
        Route::patch('/orders/{order}/payments/{payment}', 'updatePayment')->name('orders.payments.update');
        Route::get('/invoices/combined', 'combined')->name('invoices.combined');
        Route::post('/invoices/combined/payments', 'payment')->name('invoices.payments.store');
        Route::delete('/payments/{payment}', 'deletePayment')->name('payments.destroy');
        Route::get('/payments/{payment}/proof', 'paymentProof')->name('payments.proof');
        Route::post('/payments/{payment}/proof', 'uploadPaymentProof')->name('payments.proof.store');
    });

    Route::controller(CatalogController::class)->group(function (): void {
        Route::get('/products', 'products')->name('products.index');
        Route::post('/products', 'saveProduct')->name('products.store');
        Route::put('/products/{product}', 'saveProduct')->name('products.update');
        Route::delete('/products/{product}', 'deleteProduct')->name('products.destroy');
        Route::get('/addons', 'addons')->name('addons.index');
        Route::post('/addons', 'saveAddon')->name('addons.store');
        Route::put('/addons/{addon}', 'saveAddon')->name('addons.update');
        Route::delete('/addons/{addon}', 'deleteAddon')->name('addons.destroy');
    });

    Route::controller(FinanceController::class)->group(function (): void {
        Route::get('/finance', 'index')->name('finance.index');
        Route::post('/expenses', 'store')->name('expenses.store');
        Route::delete('/expenses/{expense}', 'destroy')->name('expenses.destroy');
        Route::get('/expenses/{expense}/proof', 'proof')->name('expenses.proof');
        Route::post('/expenses/{expense}/proof', 'uploadProof')->name('expenses.proof.store');
    });

    Route::controller(RentalController::class)->group(function (): void {
        Route::get('/rentals', 'index')->name('rentals.index');
        Route::post('/rental-items', 'saveItem')->name('rental-items.store');
        Route::put('/rental-items/{item}', 'saveItem')->name('rental-items.update');
        Route::post('/rentals', 'store')->name('rentals.store');
        Route::patch('/rentals/{booking}/return', 'returned')->name('rentals.return');
        Route::delete('/rentals/{booking}', 'destroy')->name('rentals.destroy');
    });

    Route::controller(ScheduleController::class)->group(function (): void {
        Route::get('/calendar', 'calendar')->name('calendar');
        Route::get('/appointments', 'appointments')->name('appointments.index');
        Route::post('/appointments', 'saveAppointment')->name('appointments.store');
        Route::put('/appointments/{appointment}', 'saveAppointment')->name('appointments.update');
        Route::delete('/appointments/{appointment}', 'deleteAppointment')->name('appointments.destroy');
    });

    Route::prefix('bank-accounts')->name('bank-accounts.')->controller(BankAccountController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{key}', 'update')->name('update');
        Route::delete('/{key}', 'destroy')->name('destroy');
    });

    Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::patch('/read-all', 'readAll')->name('read-all');
        Route::patch('/{notification}/read', 'read')->whereUuid('notification')->name('read');
    });
});
