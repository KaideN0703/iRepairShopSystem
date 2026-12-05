<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\ShopSetting;
use App\Models\Warranty;
use App\Services\EmailService;
use App\Services\InvoicePaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    public function __construct(
        public InvoicePaymentService $invoicePaymentService,
        public EmailService $emailService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Invoice::class);

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $defaultTab = $user->isCashier() ? 'queue' : 'all';
        $requestedTab = (string) $request->query('tab', $defaultTab);
        $tab = $requestedTab === 'receipts' ? 'history' : $requestedTab;
        $validTabs = $user->isCashier() ? ['queue', 'history'] : ['all', 'queue', 'history'];
        if (! in_array($tab, $validTabs, true)) {
            $tab = $defaultTab;
        }

        $allInvoices = Invoice::query()
            ->with(['customer', 'repairTicket.device', 'repairTicket.repairOrder', 'repairTicket.quotations', 'approvedQuotation', 'processedBy'])
            ->latest('id')
            ->get();

        // Eligible payment queue: Ready for pickup + Approved quotation + Unpaid (plus Paid awaiting release handover).
        $awaitingPayment = $allInvoices->filter(
            static fn (Invoice $inv): bool => (bool) ($inv->repairTicket?->isEligibleForPayment())
        )->values();

        $awaitingRelease = $allInvoices->filter(
            static fn (Invoice $inv): bool => (bool) ($inv->repairTicket?->isEligibleForRelease())
        )->values();

        $paidInvoices = $allInvoices->filter(
            static fn (Invoice $inv): bool => $inv->isPaid()
        )->values();

        $visiblePool = match ($tab) {
            'queue' => $awaitingPayment->concat($awaitingRelease)->values(),
            'history' => $paidInvoices,
            default => $user->isCashier() ? $awaitingPayment->concat($paidInvoices)->unique('id')->values() : $allInvoices,
        };

        $filtered = $searchLower === ''
            ? $visiblePool
            : $visiblePool->filter(static function (Invoice $inv) use ($searchLower): bool {
                $hay = mb_strtolower(
                    $inv->invoice_number.' '.($inv->repairTicket?->ticket_number ?? '').' '.($inv->repairTicket?->trackingReference() ?? '').' '.($inv->customer?->name ?? '').' '.($inv->repairTicket?->device?->brand_model ?? '').' '.$inv->payment_status
                );

                return str_contains($hay, $searchLower);
            })->values();

        $paidTodayTotal = (float) $paidInvoices
            ->filter(static fn (Invoice $inv): bool => $inv->paid_at !== null && $inv->paid_at->isToday())
            ->sum('total_due');

        $pickupOrders = RepairOrder::query()->with('customer')
            ->withCount(['jobs as awaiting_return_count' => fn ($query) => $query->whereIn('status', RepairTicket::RETURN_STATUSES)->whereNull('released_at')])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($searchLower): void {
                $query->whereRaw('LOWER(reference_number) LIKE ?', ['%'.$searchLower.'%'])
                    ->orWhereHas('customer', fn ($customer) => $customer->whereRaw('LOWER(name) LIKE ?', ['%'.$searchLower.'%']));
            }), fn ($query) => $query->whereHas('jobs', fn ($job) => $job->whereIn('status', RepairTicket::RETURN_STATUSES)->whereNull('released_at')))
            ->latest('id')->paginate(15, pageName: 'orders')->withQueryString();

        return view('staff.invoices', [
            'pickupOrders' => $pickupOrders,
            'invoices' => $filtered,
            'tab' => $tab,
            'tabs' => $validTabs,
            'totalInvoicesCount' => $user->isCashier() ? $awaitingPayment->count() + $paidInvoices->count() : $allInvoices->count(),
            'awaitingPaymentCount' => $awaitingPayment->count(),
            'awaitingReleaseCount' => $awaitingRelease->count(),
            'paidCount' => $paidInvoices->count(),
            'paidTodayTotal' => $paidTodayTotal,
            'search' => $search,
        ]);
    }

    public function forTicket(RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('viewAny', Invoice::class);

        if (request()->user()->isCashier()) {
            abort_unless($repairTicket->invoice && Gate::allows('view', $repairTicket->invoice), 403);
        }

        $invoice = $this->invoicePaymentService->syncInvoiceForTicket($repairTicket);

        Gate::authorize('view', $invoice);

        return redirect()->route('invoices.show', $invoice);
    }

    public function show(Invoice $invoice): View
    {
        Gate::authorize('view', $invoice);

        $invoice->load([
            'items',
            'customer',
            'approvedQuotation',
            'processedBy',
            'repairTicket.device',
            'repairTicket.repairOrder',
            'repairTicket.technician',
            'repairTicket.releasedBy',
            'repairTicket.partsUsed',
            'repairTicket.warranty',
        ]);

        $warrantyDays = $invoice->repairTicket?->warranty?->durationDays()
            ?? (int) ShopSetting::getValue('warranty_days', Warranty::DEFAULT_DURATION_DAYS);

        return view('invoices.show', [
            'invoice' => $invoice,
            'ticket' => $invoice->repairTicket,
            'warrantyDays' => $warrantyDays,
        ]);
    }

    public function addItem(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('modifyItems', $invoice);

        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $this->invoicePaymentService->addCustomItem($invoice, $validated, $request->user());

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status_message', 'Line item added to invoice.');
    }

    public function removeItem(Request $request, Invoice $invoice, InvoiceItem $item): RedirectResponse
    {
        Gate::authorize('modifyItems', $invoice);

        if ($item->invoice_id !== $invoice->id) {
            abort(404);
        }

        $this->invoicePaymentService->removeCustomItem($item, $request->user());

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status_message', 'Line item removed.');
    }

    public function recordPayment(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('recordPayment', $invoice);

        $validated = $request->validate([
            'payment_method' => ['required', 'in:Cash,GCash,Bank transfer'],
            'amount_received' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'payment_reference' => ['nullable', 'string', 'max:150'],
        ]);

        $updated = $this->invoicePaymentService->recordPayment($invoice, $validated, $request->user());

        return redirect()
            ->route('invoices.show', ['invoice' => $updated->invoice_number, 'receipt' => $request->boolean('print_receipt') ? '1' : null])
            ->with('status_message', "Payment recorded for {$updated->invoice_number}. Change to give: ₱".number_format((float) $updated->change_given, 2).'. Proceed to release device to customer.');
    }

    public function releaseDevice(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('releaseDevice', $invoice);

        $validated = $request->validate([
            'identity_confirmed' => [str_starts_with($invoice->repairTicket->ticket_number, 'JOB-') ? 'accepted' : 'nullable'],
            'received_by_name' => ['nullable', 'string', 'max:255'],
            'signature_svg_path' => ['nullable', 'string', 'max:30000'],
            'returned_accessories' => ['nullable', 'string', 'max:255'],
        ]);

        $ticket = $this->invoicePaymentService->releaseDevice(
            invoice: $invoice,
            actor: $request->user(),
            receivedByName: $validated['received_by_name'] ?? null,
            signatureSvgPath: $validated['signature_svg_path'] ?? null,
            returnedAccessories: $validated['returned_accessories'] ?? null,
        );

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status_message', "Device for {$ticket->ticket_number} has been released to {$ticket->signature_name}.");
    }

    public function emailReceipt(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('view', $invoice);

        $customerEmail = $invoice->customer?->email;
        $recipient = trim((string) $request->input('email', $customerEmail ?? ''));

        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error_message', 'Please provide a valid recipient email address.');
        }

        $result = $this->emailService->resendPaymentReceipt($invoice, $recipient, $request->user());

        if ($result['success']) {
            return back()->with('status_message', $result['message']);
        }

        return back()->with('error_message', $result['message']);
    }
}
