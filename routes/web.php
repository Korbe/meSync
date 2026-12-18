<?php

use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AddressSearchController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BusinessProfileController;
use App\Http\Controllers\CatalogItemController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoLoginController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\MailTestController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\NewsletterUnsubscribeController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FinanceEntryController;
use App\Http\Controllers\InventoryItemController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePaymentController;
use App\Http\Controllers\MaintenanceContractController;
use App\Http\Controllers\MaintenanceInvoiceController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\OfferSignatureController;
use App\Http\Controllers\SignController;
use App\Http\Controllers\ProfileDocumentController;
use App\Http\Controllers\ProfileLogoController;
use App\Http\Controllers\ProfileSignatureController;
use App\Http\Controllers\RecurringExpenseController;
use App\Http\Controllers\RecurringPaymentController;
use App\Http\Controllers\TimeSessionController;

Route::redirect('/', '/dashboard');

// Link to unsubscribe in every newsletter: signed, without login
Route::get('/newsletter/unsubscribe/{customer}', [NewsletterUnsubscribeController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{customer}', [NewsletterUnsubscribeController::class, 'store'])->middleware(['signed', 'throttle:30,1'])->name('newsletter.unsubscribe.store');

// Digital signature of an offer (QR code / link on the PDF), without login: the token is the key
Route::where(['token' => '[A-Za-z0-9]{24}'])->group(function () {
    Route::get('/a/{token}', [SignController::class, 'show'])->middleware('throttle:60,1')->name('sign.show');
    Route::post('/a/{token}', [SignController::class, 'store'])->middleware('throttle:10,1')->name('sign.store');
    Route::get('/a/{token}/{document}', [SignController::class, 'document'])
        ->whereIn('document', ['angebot', 'agb', 'datenschutz', 'avv', 'unterschrieben'])
        ->middleware('throttle:60,1')
        ->name('sign.document');
});

// One-click login with the demo user
Route::post('/demo-login', DemoLoginController::class)->middleware(['guest', 'throttle:10,1'])->name('demo.login');

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified',])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Keeps the session alive (session timeout popup). A request to an expired session is
    // a guest here: 401, unless the remember cookie logs back in.
    Route::get('/session/keep-alive', fn () => response()->noContent())->middleware('throttle:30,1')->name('session.keep-alive');

    Route::post('/user/profile/logo', [ProfileLogoController::class, 'store'])->name('profile.logo.store');
    Route::delete('/user/profile/logo', [ProfileLogoController::class, 'destroy'])->name('profile.logo.destroy');
    Route::post('/user/profile/logo-dark', [ProfileLogoController::class, 'store'])->defaults('collection', 'logo_dark')->name('profile.logo_dark.store');
    Route::delete('/user/profile/logo-dark', [ProfileLogoController::class, 'destroy'])->defaults('collection', 'logo_dark')->name('profile.logo_dark.destroy');
    Route::get('/user/profile/documents/{document}', [ProfileDocumentController::class, 'show'])->whereIn('document', ['terms', 'privacy'])->name('profile.documents.show');
    Route::post('/user/profile/documents/{document}', [ProfileDocumentController::class, 'store'])->whereIn('document', ['terms', 'privacy'])->name('profile.documents.store');
    Route::delete('/user/profile/documents/{document}', [ProfileDocumentController::class, 'destroy'])->whereIn('document', ['terms', 'privacy'])->name('profile.documents.destroy');
    Route::get('/user/profile/signature', [ProfileSignatureController::class, 'show'])->name('profile.signature.show');
    Route::post('/user/profile/signature', [ProfileSignatureController::class, 'store'])->name('profile.signature.store');
    Route::delete('/user/profile/signature', [ProfileSignatureController::class, 'destroy'])->name('profile.signature.destroy');
    Route::put('/user/business-profile', [BusinessProfileController::class, 'update'])->name('business-profile.update');
    Route::put('/user/dpa', [BusinessProfileController::class, 'updateDpa'])->name('business-profile.dpa.update');
    Route::get('/user/dpa/preview', [BusinessProfileController::class, 'previewDpa'])->name('business-profile.dpa.preview');

    Route::get('/address-search', AddressSearchController::class)->middleware('throttle:60,1')->name('address.search');
    Route::get('/customers/{customer}/vcard', [CustomerController::class, 'vcard'])->name('customers.vcard');
    Route::get('/customers/{customer}/delete', [CustomerController::class, 'delete'])->name('customers.delete');
    Route::resource('customers', CustomerController::class);

    Route::get('/contracts/{contract}/delete', [MaintenanceContractController::class, 'delete'])->name('contracts.delete');
    Route::post('/contracts/{contract}/start', [MaintenanceContractController::class, 'start'])->name('contracts.start');
    Route::get('/contracts/{contract}/pdf', [MaintenanceContractController::class, 'pdf'])->name('contracts.pdf');
    Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
    Route::post('/monitors', [MonitoringController::class, 'store'])->name('monitors.store');
    Route::put('/monitors/{monitor}', [MonitoringController::class, 'update'])->name('monitors.update');
    Route::delete('/monitors/{monitor}', [MonitoringController::class, 'destroy'])->name('monitors.destroy');
    Route::post('/monitors/{monitor}/check', [MonitoringController::class, 'check'])->name('monitors.check');
    Route::patch('/monitors/{monitor}/toggle', [MonitoringController::class, 'toggle'])->name('monitors.toggle');

    Route::get('/stopwatch', [TimeSessionController::class, 'index'])->name('stopwatch.index');
    Route::post('/stopwatch', [TimeSessionController::class, 'start'])->name('stopwatch.start');
    Route::patch('/stopwatch/{session}', [TimeSessionController::class, 'update'])->name('stopwatch.update');
    Route::post('/stopwatch/{session}/pause', [TimeSessionController::class, 'pause'])->name('stopwatch.pause');
    Route::post('/stopwatch/{session}/resume', [TimeSessionController::class, 'resume'])->name('stopwatch.resume');
    Route::post('/stopwatch/{session}/stop', [TimeSessionController::class, 'stop'])->name('stopwatch.stop');
    Route::delete('/stopwatch/{session}', [TimeSessionController::class, 'destroy'])->name('stopwatch.destroy');
    Route::put('/monitoring/order', [MonitoringController::class, 'order'])->name('monitoring.order');
    Route::delete('/monitoring/order', [MonitoringController::class, 'resetOrder'])->name('monitoring.order.reset');
    Route::resource('contracts', MaintenanceContractController::class)->except('show');
    // No own page: opening the address (link, back button) goes to the edit page instead of a 405
    Route::get('/contracts/{contract}', RedirectController::class)->defaults('destination', '/contracts/{contract}/edit')->defaults('status', 302)->whereNumber('contract');
    Route::post('/contracts/{contract}/invoices', [MaintenanceInvoiceController::class, 'store'])->name('contracts.invoices.store');
    Route::delete('/contracts/{contract}/invoices/{invoice}', [MaintenanceInvoiceController::class, 'destroy'])->name('contracts.invoices.destroy');

    Route::get('/invoices/{invoice}/delete', [InvoiceController::class, 'delete'])->name('invoices.delete');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'download'])->name('invoices.download');
    Route::post('/invoices/{invoice}/original', [InvoiceController::class, 'attachOriginal'])->name('invoices.original.store');
    Route::delete('/invoices/{invoice}/original', [InvoiceController::class, 'removeOriginal'])->name('invoices.original.destroy');
    Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
    Route::post('/invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
    Route::post('/invoices/{invoice}/payments', [InvoicePaymentController::class, 'store'])->name('invoices.payments.store');
    Route::delete('/invoices/{invoice}/payments/{payment}', [InvoicePaymentController::class, 'destroy'])->name('invoices.payments.destroy');
    Route::get('/invoices/{invoice}/payments/{payment}/receipt', [InvoicePaymentController::class, 'receipt'])->name('invoices.payments.receipt');
    Route::post('/invoices/{invoice}/payments/{payment}/receipt', [InvoicePaymentController::class, 'sendReceipt'])->name('invoices.payments.receipt.send');
    Route::resource('invoices', InvoiceController::class)->except('show');
    // No own page: opening the address (link, back button) goes to the edit page instead of a 405
    Route::get('/invoices/{invoice}', RedirectController::class)->defaults('destination', '/invoices/{invoice}/edit')->defaults('status', 302)->whereNumber('invoice');


    Route::get('/offers/{offer}/pdf', [OfferController::class, 'download'])->name('offers.download');
    Route::post('/offers/{offer}/send', [OfferController::class, 'send'])->name('offers.send');
    Route::post('/offers/{offer}/sent', [OfferController::class, 'markSent'])->name('offers.sent');
    Route::post('/offers/{offer}/accept', [OfferController::class, 'accept'])->name('offers.accept');
    Route::post('/offers/{offer}/decline', [OfferController::class, 'decline'])->name('offers.decline');
    Route::post('/offers/{offer}/reopen', [OfferController::class, 'reopen'])->name('offers.reopen');
    Route::post('/offers/{offer}/duplicate', [OfferController::class, 'duplicate'])->name('offers.duplicate');
    Route::post('/offers/{offer}/signature', [OfferSignatureController::class, 'store'])->name('offers.signature.store');
    Route::post('/offers/{offer}/signature/send', [OfferSignatureController::class, 'send'])->name('offers.signature.send');
    Route::get('/offers/{offer}/signature/qr', [OfferSignatureController::class, 'qr'])->name('offers.signature.qr');
    Route::get('/offers/{offer}/signed', [OfferSignatureController::class, 'signed'])->name('offers.signed');
    Route::post('/offers/{offer}/withdraw', [OfferSignatureController::class, 'withdraw'])->name('offers.withdraw');
    Route::post('/offers/{offer}/signature/lock', [OfferSignatureController::class, 'lock'])->name('offers.signature.lock');
    Route::delete('/offers/{offer}/signature/lock', [OfferSignatureController::class, 'unlock'])->name('offers.signature.unlock');
    Route::patch('/offers/{offer}/renew-dpa', [OfferSignatureController::class, 'renewDpa'])->name('offers.renew-dpa');
    Route::get('/offers/{offer}/paper', [OfferSignatureController::class, 'showPaper'])->name('offers.paper.show');
    Route::post('/offers/{offer}/paper', [OfferSignatureController::class, 'storePaper'])->name('offers.paper.store');
    Route::delete('/offers/{offer}/paper', [OfferSignatureController::class, 'destroyPaper'])->name('offers.paper.destroy');
    Route::resource('offers', OfferController::class)->except('show');
    // No own page: opening the address (link, back button) goes to the edit page instead of a 405
    Route::get('/offers/{offer}', RedirectController::class)->defaults('destination', '/offers/{offer}/edit')->defaults('status', 302)->whereNumber('offer');

    Route::get('/export', [ExportController::class, 'index'])->name('export.index');
    Route::get('/export/csv', [ExportController::class, 'csv'])->name('export.csv');
    Route::get('/export/zip', [ExportController::class, 'zip'])->name('export.zip');

    Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
    Route::get('/backup/download', [BackupController::class, 'download'])->name('backup.download');
    Route::post('/backup/restore', [BackupController::class, 'restore'])->name('backup.restore');

    Route::post('/newsletters/{newsletter}/test', [NewsletterController::class, 'test'])->middleware('throttle:10,1')->name('newsletters.test');
    Route::post('/newsletters/{newsletter}/send', [NewsletterController::class, 'send'])->name('newsletters.send');
    Route::resource('newsletters', NewsletterController::class)->except('show');
    // No own page: opening the address (link, back button) goes to the edit page instead of a 405
    Route::get('/newsletters/{newsletter}', RedirectController::class)->defaults('destination', '/newsletters/{newsletter}/edit')->defaults('status', 302)->whereNumber('newsletter');

    Route::get('/mail-test', [MailTestController::class, 'index'])->name('mail-test.index');
    Route::post('/mail-test', [MailTestController::class, 'send'])->middleware('throttle:10,1')->name('mail-test.send');

    Route::get('/catalog/{catalog}/delete', [CatalogItemController::class, 'delete'])->name('catalog.delete');
    Route::resource('catalog', CatalogItemController::class)->except('show');
    // No own page: opening the address (link, back button) goes to the edit page instead of a 405
    Route::get('/catalog/{catalog}', RedirectController::class)->defaults('destination', '/catalog/{catalog}/edit')->defaults('status', 302)->whereNumber('catalog');

    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('/entries', [FinanceEntryController::class, 'index'])->name('entries.index');
        Route::post('/entries', [FinanceEntryController::class, 'store'])->name('entries.store');
        Route::put('/entries/{entry}', [FinanceEntryController::class, 'update'])->name('entries.update');
        Route::delete('/entries/{entry}', [FinanceEntryController::class, 'destroy'])->name('entries.destroy');
        Route::resource('contracts', RecurringExpenseController::class)->except('show');
        Route::post('/contracts/{contract}/payments', [RecurringPaymentController::class, 'store'])->name('payments.store');
        Route::delete('/contracts/{contract}/payments', [RecurringPaymentController::class, 'destroy'])->name('payments.destroy');
        Route::post('/payments/confirm-all', [RecurringPaymentController::class, 'confirmAll'])->name('payments.confirm-all');
    });

    Route::get('/inventory/export', [InventoryItemController::class, 'csv'])->name('inventory.csv');
    Route::get('/inventory/{inventory}/delete', [InventoryItemController::class, 'delete'])->name('inventory.delete');
    Route::get('/inventory/{inventory}/receipt', [InventoryItemController::class, 'receipt'])->name('inventory.receipt');
    Route::resource('inventory', InventoryItemController::class)->except('show');
    // No own page: opening the address (link, back button) goes to the edit page instead of a 405
    Route::get('/inventory/{inventory}', RedirectController::class)->defaults('destination', '/inventory/{inventory}/edit')->defaults('status', 302)->whereNumber('inventory');
});
