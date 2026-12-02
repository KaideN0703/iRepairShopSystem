<?php

namespace App\Providers;

use App\Models\Inquiry;
use App\Models\Part;
use App\Models\RepairTicket;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use App\Services\EmailService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        try {
            if (! app()->runningUnitTests() && Schema::hasTable('shop_settings')) {
                app(EmailService::class)->configureMailer();
            }

            if (! app()->runningUnitTests() && ! file_exists(public_path('storage'))) {
                @symlink(storage_path('app/public'), public_path('storage'));
            }
        } catch (\Throwable) {
            // Handled gracefully by fallback route if symlinks are restricted
        }

        View::composer('layouts.staff', function ($view): void {
            if (! Schema::hasTable('repair_tickets')) {
                return;
            }

            $user = auth()->user();
            $canRepairs = $user !== null && ! $user->isCashier() && $user->hasModuleAccess('Repairs');
            $canParts = $user !== null && ! $user->isCashier() && $user->hasModuleAccess('Parts inventory');
            $canInvoices = $user !== null && ! $user->isTechnician() && $user->hasModuleAccess('Job orders and invoices');

            $closedStatuses = [
                RepairTicket::STATUS_RELEASED,
                RepairTicket::STATUS_ESTIMATE_DECLINED,
                RepairTicket::STATUS_CANCELLED,
                'Completed',
                'Declined / Closed',
            ];

            $openRepairsCount = 0;
            $myDiagnosesCount = 0;
            $assignedRepairsCount = 0;
            $awaitingAssignmentNavCount = 0;

            if ($canRepairs) {
                if ($user->isTechnician()) {
                    $myDiagnosesCount = RepairTicket::query()
                        ->where(static function ($q) use ($user): void {
                            $q->where('received_by_user_id', $user->id)
                                ->orWhere('diagnosed_by_user_id', $user->id);
                        })
                        ->whereIn('status', [
                            RepairTicket::STATUS_RECEIVED,
                            RepairTicket::STATUS_DIAGNOSING,
                            RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                            'Pending Diagnosis',
                            'Awaiting Approval',
                        ])
                        ->count();

                    $assignedRepairsCount = RepairTicket::query()
                        ->where('technician_id', $user->id)
                        ->whereNotIn('status', $closedStatuses)
                        ->count();

                    $openRepairsCount = $assignedRepairsCount;
                } else {
                    $openRepairsCount = RepairTicket::query()
                        ->whereNotIn('status', $closedStatuses)
                        ->count();
                }

                if ($user->isManager() || $user->isAdministrator()) {
                    $awaitingAssignmentNavCount = RepairTicket::query()
                        ->where('quotation_status', 'Approved')
                        ->whereNull('technician_id')
                        ->whereNotIn('status', $closedStatuses)
                        ->count();
                }
            }

            $paymentQueueCount = 0;
            if ($canInvoices) {
                $paymentQueueCount = RepairTicket::query()
                    ->whereIn('status', [RepairTicket::STATUS_READY_FOR_PICKUP, 'Ready for pickup', 'Completed'])
                    ->where('quotation_status', 'Approved')
                    ->whereHas('invoice', static fn ($q) => $q->where('payment_status', '!=', 'Paid'))
                    ->count();
            }

            $lowStockCount = $canParts
                ? Part::query()->whereColumn('stock_quantity', '<=', 'reorder_level')->count()
                : 0;

            $unreadNotificationsCount = $user !== null
                ? SystemNotification::query()
                    ->visibleTo($user)
                    ->where('is_read', false)
                    ->count()
                : 0;

            $topbarNotifications = $user !== null
                ? SystemNotification::query()
                    ->with('repairTicket.invoice')
                    ->visibleTo($user)
                    ->latest('id')
                    ->limit(15)
                    ->get()
                : collect();

            $shopSettings = ShopSetting::allKeyed();

            $drawerTicket = null;
            $ticketParam = request()->query('ticket');
            if ($canRepairs && is_string($ticketParam) && $ticketParam !== '') {
                $candidate = RepairTicket::query()
                    ->with([
                        'customer',
                        'device',
                        'technician',
                        'previousRepairHistory',
                        'latestQuotation',
                        'invoice',
                    ])
                    ->withCount(['partsUsed', 'photos', 'messages'])
                    ->whereRaw('UPPER(ticket_number) = ?', [strtoupper(trim($ticketParam))])
                    ->first();

                if ($candidate !== null && $user->can('view', $candidate)) {
                    $drawerTicket = $candidate;
                }
            }

            $unreadInquiriesCount = 0;
            if ($user !== null && $user->hasModuleAccess('Inquiries') && Schema::hasTable('inquiries')) {
                $unreadInquiriesCount = Inquiry::query()
                    ->whereIn('status', [Inquiry::STATUS_NEW, Inquiry::STATUS_WAITING_FOR_STAFF])
                    ->count();
            }

            $view->with([
                'shopSettings' => $shopSettings,
                'openRepairsCount' => $openRepairsCount,
                'myDiagnosesCount' => $myDiagnosesCount,
                'assignedRepairsCount' => $assignedRepairsCount,
                'awaitingAssignmentNavCount' => $awaitingAssignmentNavCount,
                'paymentQueueCount' => $paymentQueueCount,
                'lowStockCount' => $lowStockCount,
                'unreadNotificationsCount' => $unreadNotificationsCount,
                'unreadInquiriesCount' => $unreadInquiriesCount,
                'topbarNotifications' => $topbarNotifications,
                'drawerTicket' => $drawerTicket,
            ]);
        });
    }
}
