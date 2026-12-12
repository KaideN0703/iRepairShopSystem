<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\ShopSetting;
use App\Models\StockMovement;
use App\Models\Warranty;
use App\Services\EmailService;
use App\Services\InvoicePaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        $defaultTab = $user->isCashier() ? 'collect' : 'all';
        $requestedTab = (string) $request->query('tab', $defaultTab);
        $tab = match ($requestedTab) {
            'receipts' => 'history', 'queue' => 'collect', default => $requestedTab
        };
        $validTabs = $user->isCashier() ? ['collect', 'release', 'returns', 'history'] : ['all', 'collect', 'release', 'returns', 'history'];
        if (! in_array($tab, $validTabs, true)) {
            $tab = $defaultTab;
        }
        $historyToday = $tab === 'history' && $request->query('when') === 'today';

        $listRelations = ['customer', 'repairTicket.device', 'repairTicket.repairOrder', 'repairTicket.quotations', 'approvedQuotation', 'processedBy'];

        // Payment and release queues only hold devices that are still in the shop.
        $openInvoices = Invoice::query()
            ->with($listRelations)
            ->whereHas('repairTicket', static fn ($ticket) => $ticket->whereNull('released_at'))
            ->latest('id')
            ->get();

        $awaitingPayment = $openInvoices->filter(
            static fn (Invoice $inv): bool => (bool) ($inv->repairTicket?->isEligibleForPayment())
        )->values();

        $awaitingRelease = $openInvoices->filter(
            static fn (Invoice $inv): bool => (bool) ($inv->repairTicket?->isEligibleForRelease())
        )->values();

        $paidCount = Invoice::query()->where('payment_status', 'Paid')->count();
        $paidTodayTotal = (float) Invoice::query()->where('payment_status', 'Paid')->whereDate('paid_at', today())->sum('total_due');

        $matchesSearch = static function (Invoice $inv) use ($searchLower): bool {
            $hay = mb_strtolower(
                $inv->invoice_number.' '.($inv->repairTicket?->ticket_number ?? '').' '.($inv->repairTicket?->trackingReference() ?? '').' '.($inv->customer?->name ?? '').' '.($inv->repairTicket?->device?->brand_model ?? '').' '.$inv->payment_status
            );

            return str_contains($hay, $searchLower);
        };

        $invoices = match ($tab) {
            'collect' => $awaitingPayment,
            'release' => $awaitingRelease,
            'returns' => collect(),
            default => Invoice::query()
                ->with($listRelations)
                ->when($tab === 'history', static fn ($query) => $query->where('payment_status', 'Paid'))
                ->when($historyToday, static fn ($query) => $query->whereDate('paid_at', today()))
                ->when($search !== '', static fn ($query) => $query->where(static function ($match) use ($search): void {
                    $like = '%'.$search.'%';
                    $match->where('invoice_number', 'like', $like)
                        ->orWhere('payment_status', 'like', $like)
                        ->orWhereHas('customer', static fn ($customer) => $customer->where('name', 'like', $like))
                        ->orWhereHas('repairTicket', static fn ($ticket) => $ticket->where('ticket_number', 'like', $like)
                            ->orWhereHas('device', static fn ($device) => $device->where('brand_model', 'like', $like))
                            ->orWhereHas('repairOrder', static fn ($order) => $order->where('reference_number', 'like', $like)));
                }))
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
        };
        if ($invoices instanceof Collection && $searchLower !== '') {
            $invoices = $invoices->filter($matchesSearch)->values();
        }

        $returnJobs = RepairTicket::query()->with(['customer', 'device', 'repairOrder'])
            ->whereNotNull('repair_order_id')->whereIn('status', RepairTicket::RETURN_STATUSES)->whereNull('released_at');
        $returnCount = (clone $returnJobs)->count();
        $returnJobs = $tab === 'returns' ? $returnJobs
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('ticket_number', 'like', '%'.$search.'%')
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('device', fn ($device) => $device->where('brand_model', 'like', '%'.$search.'%'))
                    ->orWhereHas('repairOrder', fn ($order) => $order->where('reference_number', 'like', '%'.$search.'%'));
            }))->latest('id')->paginate(15)->withQueryString() : null;

        $pickupOrders = $search !== '' && $tab !== 'returns' ? RepairOrder::query()->with('customer')
            ->where(function ($query) use ($search): void {
                $query->where('reference_number', 'like', '%'.$search.'%')
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$search.'%'));
            })->latest('id')->paginate(15, pageName: 'orders')->withQueryString() : null;

        return view('staff.invoices', [
            'pickupOrders' => $pickupOrders,
            'returnJobs' => $returnJobs,
            'returnCount' => $returnCount,
            'invoices' => $invoices,
            'tab' => $tab,
            'historyToday' => $historyToday,
            'tabs' => $validTabs,
            'totalInvoicesCount' => $user->isCashier() ? $awaitingPayment->count() + $paidCount : Invoice::query()->count(),
            'awaitingPaymentCount' => $awaitingPayment->count(),
            'awaitingReleaseCount' => $awaitingRelease->count(),
            'paidCount' => $paidCount,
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

        $invoice = $repairTicket->invoice ?? abort(404);

        Gate::authorize('view', $invoice);

        return redirect()->route('invoices.show', $invoice);
    }

    public function recover(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('viewAny', Invoice::class);
        abort_unless($request->user()->isAdministrator(), 403);

        $invoice = $this->invoicePaymentService->recoverMissingInvoice($repairTicket);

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
            'partUsageNotes' => StockMovement::query()->where('repair_ticket_id', $invoice->repair_ticket_id)
                ->whereNull('warranty_claim_id')->where('type', StockMovement::TYPE_USED)
                ->whereIn('reason', StockMovement::REPAIR_PART_SCOPES)
                ->orderBy('id')->get()->groupBy('part_id'),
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

        $validated = $request->validate(InvoicePaymentService::PAYMENT_RULES);

        $updated = $this->invoicePaymentService->recordPayment($invoice, $validated, $request->user());

        return redirect()
            ->route('invoices.show', ['invoice' => $updated->invoice_number, 'receipt' => $request->boolean('print_receipt') ? '1' : null])
            ->with('status_message', "Payment recorded for {$updated->invoice_number}. Change to give: ₱".number_format((float) $updated->change_given, 2).'. Proceed to release device to customer.');
    }

    public function releaseDevice(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('releaseDevice', $invoice);

        $validated = $request->validate([
            'identity_confirmed' => ['accepted'],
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
