<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AddressLookupController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\CustomerReviewController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\RepairOrderController;
use App\Http\Controllers\RepairTicketController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TeamReportController;
use App\Http\Controllers\WarrantyController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\CustomerReview;
use App\Models\Service;
use App\Models\ShopSetting;
use App\Services\CustomerReviewService;
use Illuminate\Support\Facades\Route;

// Public Landing Page (iRepairLink)
Route::get('/', function (CustomerReviewService $reviewService) {
    $ratingSummary = $reviewService->summaryMetrics();

    $customerReviews = CustomerReview::query()
        ->published()
        ->withFeedback()
        ->with([
            'customer',
            'repairTicket.device',
            'repairTicket.latestQuotation',
            'repairTicket.inquiry',
            'images',
        ])
        ->latest('id')
        ->limit(6)
        ->get();

    $services = Service::query()->active()->ordered()->get();
    $shopAddresses = ShopSetting::shopAddressesList();

    return view('welcome', [
        'ratingSummary' => $ratingSummary,
        'customerReviews' => $customerReviews,
        'services' => $services,
        'shopAddresses' => $shopAddresses,
    ]);
})->name('home');

// Public Expanded Customer Reviews Collection
Route::get('/customer-reviews', [CustomerReviewController::class, 'publicIndex'])->name('reviews.public');

// Public Customer Tracking Portal (Mobile-first)
Route::get('/track', [CustomerPortalController::class, 'show'])->middleware('throttle:60,1,portal-track:')->name('portal.track');
Route::post('/track/verify', [CustomerPortalController::class, 'verifyAccess'])->middleware('throttle:5,1,portal-verify:')->name('portal.access.verify');
Route::get('/track/messages/{message}/attachment', [CustomerPortalController::class, 'messageAttachment'])->name('portal.messages.attachment');
Route::post('/track/messages', [CustomerPortalController::class, 'sendMessage'])->middleware('throttle:20,1')->name('portal.messages.store');
Route::post('/track/reviews', [CustomerReviewController::class, 'store'])->middleware('throttle:10,1')->name('portal.reviews.store');
Route::patch('/track/reviews/{review}', [CustomerReviewController::class, 'update'])->middleware('throttle:10,1')->name('portal.reviews.update');
Route::get('/review-images/{reviewImage}', [CustomerReviewController::class, 'viewImage'])->name('reviews.images.view');
Route::post('/track/quotations/{quotation}/decision', [CustomerPortalController::class, 'decideQuotation'])->middleware('throttle:20,1')->name('portal.quotations.decision');
Route::post('/track/inquiries', [InquiryController::class, 'store'])->middleware('throttle:10,1')->name('portal.inquiries.store');
Route::get('/inquiry/track', [InquiryController::class, 'trackForm'])->name('inquiry.track');
Route::post('/inquiry/track/otp', [InquiryController::class, 'requestOtp'])->middleware('throttle:5,1')->name('inquiry.track.otp');
Route::post('/inquiry/track/verify', [InquiryController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('inquiry.track.verify');
Route::get('/inquiry/c/{token}', [InquiryController::class, 'customerConversation'])->name('inquiry.conversation');
Route::post('/inquiry/c/{token}/messages', [InquiryController::class, 'customerReply'])->middleware('throttle:20,1')->name('inquiry.conversation.reply');
Route::get('/inquiry/c/{token}/poll', [InquiryController::class, 'customerPoll'])->name('inquiry.conversation.poll');
Route::post('/inquiry/c/{token}/typing', [InquiryController::class, 'customerTyping'])->middleware('throttle:60,1')->name('inquiry.conversation.typing');
Route::get('/inquiry/c/{token}/attachments/{attachment}', [InquiryController::class, 'customerAttachment'])->name('inquiry.conversation.attachment');
Route::get('/repair-photos-view/{photo}', [RepairTicketController::class, 'viewPhoto'])->name('repairs.photos.view');

// Staff Authentication (Separate private URL known only to staff & admin)
$staffLoginPath = trim((string) config('auth.staff_login_path', 'staff-portal'), '/') ?: 'staff-portal';

Route::middleware('guest')->group(function () use ($staffLoginPath): void {
    Route::get('/'.$staffLoginPath, [AuthController::class, 'showLogin'])->name('login');
    Route::post('/'.$staffLoginPath, [AuthController::class, 'login'])->middleware('throttle:30,1')->name('login.submit');
    Route::get('/'.$staffLoginPath.'/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.request');
    Route::post('/'.$staffLoginPath.'/forgot-password', [AuthController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/'.$staffLoginPath.'/reset-password/{token}', [AuthController::class, 'showResetForm'])->name('password.reset');
    Route::post('/'.$staffLoginPath.'/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1')->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Authenticated Staff Workspace
Route::middleware(['auth', EnsureUserIsActive::class])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/scan', [DashboardController::class, 'scanLookup'])->name('scan.lookup');
    Route::get('/search', GlobalSearchController::class)->middleware('throttle:120,1')->name('search.global');

    // Signed-in staff member's own account
    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1')->name('account.password.update');

    // Philippine Standard Geographic Code (PSGC) Address Autocomplete & Cascading Lookups
    Route::prefix('api/addresses')->middleware('throttle:180,1')->name('addresses.')->group(function (): void {
        Route::get('/search', [AddressLookupController::class, 'search'])->name('search');
        Route::get('/regions', [AddressLookupController::class, 'regions'])->name('regions');
        Route::get('/provinces', [AddressLookupController::class, 'provinces'])->name('provinces');
        Route::get('/cities', [AddressLookupController::class, 'cities'])->name('cities');
        Route::get('/barangays', [AddressLookupController::class, 'barangays'])->name('barangays');
    });

    // Customer Inquiries & Messaging Workspace
    Route::get('/inquiries', [InquiryController::class, 'index'])->name('inquiries.index');
    Route::get('/inquiries/{inquiry}/poll', [InquiryController::class, 'staffPoll'])->name('inquiries.poll');
    Route::post('/inquiries/{inquiry}/typing', [InquiryController::class, 'staffTyping'])->middleware('throttle:60,1')->name('inquiries.typing');
    Route::post('/inquiries/{inquiry}/messages', [InquiryController::class, 'staffReply'])->name('inquiries.messages.store');
    Route::patch('/inquiries/{inquiry}/status', [InquiryController::class, 'updateStatus'])->name('inquiries.status');
    Route::delete('/inquiries/{inquiry}', [InquiryController::class, 'destroy'])->name('inquiries.destroy');
    Route::get('/inquiries/{inquiry}/convert', [InquiryController::class, 'convertToRepair'])->name('inquiries.convert');
    Route::post('/inquiries/{inquiry}/convert', [RepairTicketController::class, 'storeInquiryIntake'])->name('inquiries.convert.store');
    Route::get('/inquiries/{inquiry}/attachments/{attachment}', [InquiryController::class, 'staffAttachment'])->name('inquiries.attachments.show');

    // Manager Technician Assignment Queue
    Route::get('/assignments', [RepairTicketController::class, 'assignmentsIndex'])->name('assignments.index');

    // Repairs & Devices
    Route::get('/repairs', [RepairTicketController::class, 'index'])->name('repairs.index');
    Route::get('/repairs/intake-customers', [RepairTicketController::class, 'intakeCustomers'])->middleware('throttle:120,1')->name('repairs.intake-customers');
    Route::get('/repairs/create', [RepairTicketController::class, 'create'])->name('repairs.create');
    Route::post('/repairs', [RepairTicketController::class, 'store'])->name('repairs.store');
    Route::post('/repairs/quick', [RepairTicketController::class, 'quickStore'])->name('repairs.quick-store');
    Route::get('/repair-orders/{repairOrder}', [RepairOrderController::class, 'show'])->name('repair-orders.show');
    Route::get('/repair-orders/{repairOrder}/receipt', [RepairOrderController::class, 'receipt'])->name('repair-orders.receipt');
    Route::get('/repair-orders/{repairOrder}/quotation', [RepairOrderController::class, 'quotation'])->name('repair-orders.quotation');
    Route::post('/repair-orders/{repairOrder}/payments', [RepairOrderController::class, 'pay'])->name('repair-orders.pay');
    Route::get('/repair-orders/{repairOrder}/payments/{payment}', [RepairOrderController::class, 'paymentReceipt'])->whereNumber('payment')->name('repair-orders.payment-receipt');
    Route::post('/repair-orders/{repairOrder}/releases', [RepairOrderController::class, 'release'])->name('repair-orders.release');
    Route::get('/repair-orders/{repairOrder}/releases/{release}', [RepairOrderController::class, 'releaseReceipt'])->whereNumber('release')->name('repair-orders.release-receipt');
    Route::get('/repairs/{repairTicket}', [RepairTicketController::class, 'show'])->name('repairs.show');
    Route::post('/repairs/{repairTicket}/claim', [RepairTicketController::class, 'claim'])->name('repairs.claim');
    Route::post('/repairs/{repairTicket}/assign', [RepairTicketController::class, 'assignTechnician'])->name('repairs.assign');
    Route::post('/repairs/{repairTicket}/cancel', [RepairTicketController::class, 'cancel'])->name('repairs.cancel');
    Route::patch('/repairs/{repairTicket}/status', [RepairTicketController::class, 'updateStatus'])->name('repairs.status');
    Route::patch('/repairs/{repairTicket}/devices/{ticketDevice}/status', [RepairTicketController::class, 'updateDeviceStatus'])->name('repairs.devices.status');
    Route::patch('/repairs/{repairTicket}/details', [RepairTicketController::class, 'updateDetails'])->name('repairs.details');
    Route::get('/repairs/{repairTicket}/quotations/{quotation}/document', [RepairTicketController::class, 'quotationDocument'])->name('repairs.quotations.document');
    Route::post('/repairs/{repairTicket}/quotations', [RepairTicketController::class, 'storeQuotation'])->name('repairs.quotations.store');
    Route::post('/repairs/{repairTicket}/quotations/{quotation}/decision', [RepairTicketController::class, 'decideQuotation'])->name('repairs.quotations.decision');
    Route::post('/repairs/{repairTicket}/parts', [RepairTicketController::class, 'attachPart'])->name('repairs.parts.attach');
    Route::post('/repairs/{repairTicket}/parts/damaged', [RepairTicketController::class, 'reportDamagedPart'])->name('repairs.parts.damaged');
    Route::delete('/repairs/{repairTicket}/parts/{ticketPart}', [RepairTicketController::class, 'removePart'])->name('repairs.parts.remove');
    Route::post('/repairs/{repairTicket}/notes', [RepairTicketController::class, 'addNote'])->name('repairs.notes.store');
    Route::post('/repairs/{repairTicket}/photos', [RepairTicketController::class, 'uploadPhoto'])->name('repairs.photos.store');
    Route::delete('/repairs/{repairTicket}/photos/{photo}', [RepairTicketController::class, 'destroyPhoto'])->name('repairs.photos.destroy');
    Route::post('/repairs/{repairTicket}/reply', [RepairTicketController::class, 'sendReply'])->name('repairs.messages.reply');
    Route::post('/repairs/{repairTicket}/resend-email', [RepairTicketController::class, 'resendEmail'])->name('repairs.resend-email');

    Route::get('/devices', [RepairTicketController::class, 'devices'])->name('devices.index');

    // Customers
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');

    // Parts Inventory & Suppliers
    Route::get('/parts', [InventoryController::class, 'index'])->name('parts.index');
    Route::post('/parts/scan', [InventoryController::class, 'scan'])->name('parts.scan');
    Route::post('/parts', [InventoryController::class, 'store'])->name('parts.store');
    Route::patch('/parts/{part}', [InventoryController::class, 'update'])->name('parts.update');
    Route::delete('/parts/{part}', [InventoryController::class, 'destroy'])->name('parts.destroy');
    Route::post('/parts/{part}/stock', [InventoryController::class, 'adjustStock'])->name('parts.stock');
    Route::post('/parts/{part}/reorder', [InventoryController::class, 'requestReorder'])->name('parts.reorder');
    Route::get('/parts/{part}/movements', [InventoryController::class, 'movements'])->name('parts.movements');
    Route::post('/parts/stock-counts', [InventoryController::class, 'startStockCount'])->name('parts.stock-counts.store');
    Route::patch('/parts/stock-counts/{stockCount}', [InventoryController::class, 'saveStockCount'])->name('parts.stock-counts.update');
    Route::post('/parts/stock-counts/{stockCount}/finalize', [InventoryController::class, 'finalizeStockCount'])->name('parts.stock-counts.finalize');

    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
    Route::post('/suppliers/purchases', [SupplierController::class, 'storePurchase'])->name('suppliers.purchases.store');

    // Job Orders, Invoices, Payments & Device Release
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('/repairs/{repairTicket}/invoice', [InvoiceController::class, 'recover'])->name('invoices.recover');
    Route::get('/repairs/{repairTicket}/invoice', [InvoiceController::class, 'forTicket'])->name('invoices.for-ticket');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('/invoices/{invoice}/items', [InvoiceController::class, 'addItem'])->name('invoices.items.store');
    Route::delete('/invoices/{invoice}/items/{item}', [InvoiceController::class, 'removeItem'])->name('invoices.items.destroy');
    Route::post('/invoices/{invoice}/pay', [InvoiceController::class, 'recordPayment'])->name('invoices.pay');
    Route::post('/invoices/{invoice}/release', [InvoiceController::class, 'releaseDevice'])->name('invoices.release');
    Route::post('/invoices/{invoice}/email-receipt', [InvoiceController::class, 'emailReceipt'])->name('invoices.email-receipt');

    // Warranty Claims & Coverage
    Route::get('/warranty', [WarrantyController::class, 'index'])->name('warranty.index');
    Route::get('/warranty/lookup', [WarrantyController::class, 'lookupRepair'])->middleware('throttle:120,1')->name('warranty.lookup');
    Route::post('/warranty/claims', [WarrantyController::class, 'storeClaim'])->name('warranty.claims.store');
    Route::get('/warranty/claims/{claim}', [WarrantyController::class, 'show'])->name('warranty.claims.show');
    Route::post('/warranty/claims/{claim}/start-inspection', [WarrantyController::class, 'startInspection'])->name('warranty.claims.start-inspection');
    Route::post('/warranty/claims/{claim}/inspect', [WarrantyController::class, 'submitInspection'])->name('warranty.claims.inspect');
    Route::post('/warranty/claims/{claim}/manager-decision', [WarrantyController::class, 'managerDecision'])->name('warranty.claims.manager-decision');
    Route::post('/warranty/claims/{claim}/start-repair', [WarrantyController::class, 'startRepair'])->name('warranty.claims.start-repair');
    Route::post('/warranty/claims/{claim}/parts', [WarrantyController::class, 'attachPart'])->name('warranty.claims.parts.attach');
    Route::delete('/warranty/claims/{claim}/parts/{claimPart}', [WarrantyController::class, 'removePart'])->name('warranty.claims.parts.remove');
    Route::post('/warranty/claims/{claim}/quality-check', [WarrantyController::class, 'submitQualityCheck'])->name('warranty.claims.quality-check');
    Route::post('/warranty/claims/{claim}/release', [WarrantyController::class, 'releaseAndClose'])->name('warranty.claims.release');
    Route::post('/warranty/claims/{claim}/convert-paid', [WarrantyController::class, 'convertToPaidRepair'])->name('warranty.claims.convert-paid');
    Route::patch('/warranty/claims/{claim}/toggle', [WarrantyController::class, 'toggleClaim'])->name('warranty.claims.toggle');

    // Team & Reports
    Route::get('/technicians', [TeamReportController::class, 'technicians'])->name('technicians.index');
    Route::patch('/technicians/{technician}', [TeamReportController::class, 'updateTechnician'])->name('technicians.update');

    Route::get('/reports', [TeamReportController::class, 'reports'])->name('reports.index');
    Route::get('/reports/export', [TeamReportController::class, 'exportCsv'])->name('reports.export');

    // Admin & Manager (Notifications, Services, Customer Reviews, Users & Roles, Audit Trail, Backup & Restore, Settings)
    Route::get('/notifications', [AdminController::class, 'notifications'])->name('notifications.index');
    Route::post('/notifications/read-all', [AdminController::class, 'markAllNotificationsRead'])->name('notifications.read-all');

    Route::get('/services', [AdminController::class, 'services'])->name('services.index');
    Route::post('/services', [AdminController::class, 'storeService'])->name('services.store');
    Route::patch('/services/{service}', [AdminController::class, 'updateService'])->name('services.update');
    Route::delete('/services/{service}', [AdminController::class, 'destroyService'])->name('services.destroy');

    Route::get('/reviews', [CustomerReviewController::class, 'staffIndex'])->name('reviews.index');
    Route::patch('/reviews/{review}/moderate', [CustomerReviewController::class, 'moderate'])->name('reviews.moderate');

    Route::get('/users', [AdminController::class, 'users'])->name('users.index');
    Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
    Route::put('/users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
    Route::delete('/users/{user}', [AdminController::class, 'destroyUser'])->name('users.destroy');
    Route::post('/users/permissions', [AdminController::class, 'togglePermission'])->name('users.permissions.toggle');

    Route::get('/audit', [AdminController::class, 'audit'])->name('audit.index');
    Route::get('/audit/export', [AdminController::class, 'exportAudit'])->name('audit.export');

    Route::get('/backups', [AdminController::class, 'backups'])->name('backups.index');
    Route::post('/backups', [AdminController::class, 'createBackup'])->name('backups.store');
    Route::post('/backups/offsite-now', [AdminController::class, 'runOffsiteBackupNow'])->name('backups.offsite-now');
    Route::post('/backups/settings', [AdminController::class, 'updateBackupSettings'])->name('backups.settings');
    Route::get('/backups/{backup}/download', [AdminController::class, 'downloadBackup'])->name('backups.download');
    Route::post('/backups/{backup}/restore', [AdminController::class, 'restoreBackup'])->name('backups.restore');

    Route::get('/settings', [AdminController::class, 'settings'])->name('settings.index');
    Route::post('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
    Route::post('/settings/test-email', [AdminController::class, 'sendTestEmail'])->name('settings.test-email');
});

// Fallback route to serve uploaded storage files when public/storage symlink is missing on online hosting
Route::get('/storage/{path}', function (string $path) {
    if (str_contains($path, '..') || str_starts_with($path, '/') || str_starts_with($path, '\\')) {
        abort(404);
    }

    abort_if(str_starts_with(strtolower($path), 'repair-photos/') || str_starts_with(strtolower($path), 'portal-attachments/'), 404);

    $basePath = realpath(storage_path('app/public'));
    $targetPath = storage_path('app/public/'.$path);
    $realTarget = realpath($targetPath);

    if ($basePath !== false && $realTarget !== false && str_starts_with($realTarget, $basePath) && is_file($realTarget)) {
        return response()->file($realTarget, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    abort(404);
})->where('path', '.*')->name('storage.fallback');
