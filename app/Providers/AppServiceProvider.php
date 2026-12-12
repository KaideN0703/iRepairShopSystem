<?php

namespace App\Providers;

use App\Models\Inquiry;
use App\Models\Part;
use App\Models\RepairTicket;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use App\Models\WarrantyClaim;
use App\Services\EmailService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $helpersPath = app_path('Support/helpers.php');
        if (is_file($helpersPath)) {
            require_once $helpersPath;
        }
    }

    public function boot(): void
    {
        Password::defaults(static fn (): Password => Password::min(8)->letters()->mixedCase()->numbers());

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
            $adminDashboard = $user?->isAdministrator() && request()->routeIs('dashboard') ? $view->getData() : [];

            $closedStatuses = [RepairTicket::STATUS_RELEASED, ...RepairTicket::RETURN_STATUSES];

            $openRepairsCount = 0;
            $myDiagnosesCount = 0;
            $assignedRepairsCount = 0;
            $awaitingAssignmentNavCount = 0;

            if ($canRepairs) {
                if ($user->isTechnician()) {
                    $myDiagnosesCount = RepairTicket::query()
                        ->intakeQueueFor($user)
                        ->count();

                    $assignedRepairsCount = RepairTicket::query()
                        ->where('technician_id', $user->id)
                        ->whereNotIn('status', $closedStatuses)
                        ->count();

                    $openRepairsCount = $assignedRepairsCount;
                } else {
                    $openRepairsCount = isset($adminDashboard['activeRepairCount'], $adminDashboard['readyForPickupCount'])
                        ? $adminDashboard['activeRepairCount'] + $adminDashboard['readyForPickupCount']
                        : RepairTicket::query()->whereNotIn('status', $closedStatuses)->count();
                }

                if ($user->isManager() || $user->isAdministrator()) {
                    $awaitingAssignmentNavCount = $adminDashboard['awaitingAssignmentCount'] ?? RepairTicket::query()
                        ->awaitingTechnicianAssignment()
                        ->count();
                }
            }

            $paymentQueueCount = 0;
            if ($canInvoices && $user->isCashier()) {
                $paymentQueueCount = RepairTicket::query()->atPickupCounter()->count();
            } elseif ($canInvoices) {
                $paymentQueueCount = RepairTicket::query()
                    ->whereNull('released_at')
                    ->whereIn('status', RepairTicket::storedStatusesFor(RepairTicket::STATUS_READY_FOR_PICKUP))
                    ->where('quotation_status', 'Approved')
                    ->whereHas('invoice', static fn ($q) => $q->where('payment_status', '!=', 'Paid'))
                    ->count();
            }

            $lowStockCount = $adminDashboard['lowStockAlertCount'] ?? ($canParts
                ? Part::query()->atReorderLevel()->count()
                : 0);

            $unreadNotificationsCount = $user !== null
                ? SystemNotification::query()
                    ->visibleTo($user)
                    ->unreadFor($user)
                    ->count()
                : 0;

            $topbarNotifications = $user !== null
                ? SystemNotification::query()
                    ->with(['repairTicket.invoice', 'readByUsers'])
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

            $warrantyClaimsNavCount = 0;
            if ($user !== null && $user->hasModuleAccess('Warranty') && Schema::hasTable('warranty_claims')) {
                $warrantyClaimsNavCount = match (true) {
                    $user->isCashier() => WarrantyClaim::query()
                        ->whereIn('status', WarrantyClaim::RELEASE_QUEUE_STATUSES)
                        ->whereNull('released_at')
                        ->count(),
                    $user->isManager() => WarrantyClaim::query()
                        ->where('status', WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL)
                        ->count(),
                    $user->isTechnician() => WarrantyClaim::query()
                        ->whereIn('status', [
                            WarrantyClaim::STATUS_PENDING_INSPECTION,
                            WarrantyClaim::STATUS_UNDER_INSPECTION,
                            WarrantyClaim::STATUS_APPROVED,
                            WarrantyClaim::STATUS_IN_PROGRESS,
                        ])
                        ->count(),
                    default => WarrantyClaim::query()
                        ->whereNotIn('status', WarrantyClaim::CLOSED_STATUSES)
                        ->count(),
                };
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
                'warrantyClaimsNavCount' => $warrantyClaimsNavCount,
                'topbarNotifications' => $topbarNotifications,
                'drawerTicket' => $drawerTicket,
            ]);
        });
    }
}
