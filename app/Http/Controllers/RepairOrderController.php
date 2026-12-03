<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\User;
use App\Services\InvoicePaymentService;
use App\Services\RepairOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RepairOrderController extends Controller
{
    public function __construct(public RepairOrderService $orders, public InvoicePaymentService $payments) {}

    public function show(Request $request, RepairOrder $repairOrder): View
    {
        $repairOrder->load(['customer', 'jobs.device', 'jobs.ticketDevices.device', 'jobs.technician', 'jobs.invoice', 'jobs.quotations', 'jobs.latestQuotation']);
        $this->authorizeView($request->user(), $repairOrder);

        $jobs = $request->user()->isTechnician()
            ? $repairOrder->jobs->filter(fn (RepairTicket $job): bool => Gate::allows('view', $job))
            : $repairOrder->jobs;

        return view('repairs.order', [
            'order' => $repairOrder,
            'jobs' => $jobs,
            'summary' => $this->orders->summary($repairOrder),
            'canProcess' => $this->canProcess($request->user()),
            'payments' => Gate::allows('viewAny', Invoice::class) ? $repairOrder->payments : collect(),
            'releases' => Gate::allows('viewAny', Invoice::class) ? $repairOrder->releases : collect(),
        ]);
    }

    public function receipt(Request $request, RepairOrder $repairOrder): View
    {
        $repairOrder->load(['customer', 'jobs.device', 'jobs.ticketDevices.device']);
        $this->authorizeView($request->user(), $repairOrder);
        abort_if($request->user()->isTechnician() && $repairOrder->received_by_user_id !== $request->user()->id, 403);

        return view('repairs.order-receipt', ['order' => $repairOrder]);
    }

    public function pay(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        abort_unless($this->canProcess($request->user()), 403);
        $data = $request->validate([
            'devices' => ['required', 'array', 'min:1', 'max:25'],
            'devices.*' => ['required', 'integer', 'distinct'],
            'payment_method' => ['required', 'in:Cash,GCash,Bank transfer'],
            'amount_received' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'payment_reference' => ['nullable', 'string', 'max:150'],
        ]);

        $payment = $this->payments->recordOrderPayment($repairOrder, array_map('intval', $data['devices']), $data, $request->user());

        return to_route('repair-orders.payment-receipt', [$repairOrder, $payment])
            ->with('status_message', 'Payment recorded.');
    }

    public function release(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        abort_unless($this->canProcess($request->user()), 403);
        $data = $request->validate([
            'devices' => ['required', 'array', 'min:1', 'max:25'],
            'devices.*' => ['required', 'integer', 'distinct'],
            'recipient' => ['required', 'string', 'max:255'],
            'identity_confirmed' => ['accepted'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $release = $this->payments->releaseOrderDevices($repairOrder, array_map('intval', $data['devices']), $request->user(), $data['recipient'], $data['notes'] ?? null);

        return to_route('repair-orders.release-receipt', [$repairOrder, $release])
            ->with('status_message', 'Selected devices recorded as handed over.');
    }

    public function paymentReceipt(RepairOrder $repairOrder, int $payment): View
    {
        Gate::authorize('viewAny', Invoice::class);
        $transaction = $repairOrder->payments()->with('invoices.repairTicket.device')->findOrFail($payment);

        return view('repairs.order-transaction', ['order' => $repairOrder, 'payment' => $transaction, 'release' => null]);
    }

    public function releaseReceipt(RepairOrder $repairOrder, int $release): View
    {
        Gate::authorize('viewAny', Invoice::class);
        $transaction = $repairOrder->releases()->with(['jobs.device', 'jobs.ticketDevices.device'])->findOrFail($release);

        return view('repairs.order-transaction', ['order' => $repairOrder, 'payment' => null, 'release' => $transaction]);
    }

    private function canProcess(User $user): bool
    {
        return ($user->isCashier() || $user->isAdministrator()) && Gate::allows('viewAny', Invoice::class);
    }

    private function authorizeView(User $user, RepairOrder $order): void
    {
        abort_unless(
            $order->jobs->contains(fn (RepairTicket $job): bool => Gate::allows('view', $job))
            || ($user->isCashier() && Gate::allows('viewAny', Invoice::class)),
            403,
        );
    }
}
