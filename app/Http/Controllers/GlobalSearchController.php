<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Command palette record search. Every group is limited to records the signed-in user may open.
 */
class GlobalSearchController extends Controller
{
    private const PER_GROUP = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']]);
        $user = $request->user();
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($validated['q'])).'%';

        $groups = array_values(array_filter([
            ['label' => 'Repairs', 'items' => $this->repairs($user, $like)],
            ['label' => 'Repair orders', 'items' => $this->counterOrders($user, $like)],
            ['label' => 'Invoices', 'items' => $this->invoices($user, $like)],
            ['label' => 'Customers', 'items' => $this->customers($user, $like)],
            ['label' => 'Parts', 'items' => $this->parts($user, $like)],
            ['label' => 'Inquiries', 'items' => $this->inquiries($user, $like)],
        ], static fn (array $group): bool => $group['items'] !== []));

        return response()->json(['groups' => $groups]);
    }

    /**
     * @return list<array{title: string, subtitle: string, url: string, icon: string}>
     */
    private function repairs(User $user, string $like): array
    {
        if ($user->isCashier() || ! $user->hasModuleAccess('Repairs')) {
            return [];
        }

        return RepairTicket::query()
            ->with(['customer', 'device', 'repairOrder'])
            ->where(static function ($query) use ($like): void {
                $query->where('ticket_number', 'like', $like)
                    ->orWhereHas('repairOrder', static fn ($order) => $order->where('reference_number', 'like', $like))
                    ->orWhereHas('customer', static fn ($customer) => $customer->where('name', 'like', $like))
                    ->orWhereHas('device', static fn ($device) => $device->where('brand_model', 'like', $like));
            })
            ->latest('id')
            ->limit(40)
            ->get()
            ->filter(static fn (RepairTicket $ticket): bool => Gate::forUser($user)->allows('view', $ticket))
            ->take(self::PER_GROUP)
            ->map(static fn (RepairTicket $ticket): array => [
                'title' => $ticket->ticket_number.' · '.($ticket->device?->brand_model ?? 'Device'),
                'subtitle' => ($ticket->customer?->name ?? 'Customer').' · '.$ticket->status,
                'url' => route('repairs.show', $ticket),
                'icon' => 'wrench',
            ])
            ->values()
            ->all();
    }

    /**
     * Cashiers open repair orders from the counter instead of the repair workspace.
     *
     * @return list<array{title: string, subtitle: string, url: string, icon: string}>
     */
    private function counterOrders(User $user, string $like): array
    {
        if (! $user->isCashier() || ! Gate::forUser($user)->allows('viewAny', Invoice::class)) {
            return [];
        }

        return RepairOrder::query()
            ->with(['customer', 'jobs'])
            ->where(static function ($query) use ($like): void {
                $query->where('reference_number', 'like', $like)
                    ->orWhereHas('customer', static fn ($customer) => $customer->where('name', 'like', $like))
                    ->orWhereHas('jobs', static fn ($job) => $job->where('ticket_number', 'like', $like));
            })
            ->latest('id')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(static fn (RepairOrder $order): array => [
                'title' => $order->reference_number,
                'subtitle' => ($order->customer?->name ?? 'Customer').' · '.$order->jobs->count().' '.str('device')->plural($order->jobs->count()),
                'url' => route('repair-orders.show', $order),
                'icon' => 'wallet',
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{title: string, subtitle: string, url: string, icon: string}>
     */
    private function invoices(User $user, string $like): array
    {
        if (! Gate::forUser($user)->allows('viewAny', Invoice::class)) {
            return [];
        }

        return Invoice::query()
            ->with(['customer', 'repairTicket'])
            ->where(static function ($query) use ($like): void {
                $query->where('invoice_number', 'like', $like)
                    ->orWhereHas('customer', static fn ($customer) => $customer->where('name', 'like', $like));
            })
            ->latest('id')
            ->limit(40)
            ->get()
            ->filter(static fn (Invoice $invoice): bool => Gate::forUser($user)->allows('view', $invoice))
            ->take(self::PER_GROUP)
            ->map(static fn (Invoice $invoice): array => [
                'title' => $invoice->invoice_number,
                'subtitle' => ($invoice->customer?->name ?? 'Customer').' · ₱'.number_format((float) $invoice->total_due, 2).' · '.$invoice->payment_status,
                'url' => route('invoices.show', $invoice),
                'icon' => 'receipt',
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{title: string, subtitle: string, url: string, icon: string}>
     */
    private function customers(User $user, string $like): array
    {
        if (! Gate::forUser($user)->allows('viewAny', Customer::class)) {
            return [];
        }

        return Customer::query()
            ->where(static function ($query) use ($like): void {
                $query->where('name', 'like', $like)
                    ->orWhere('mobile', 'like', $like)
                    ->orWhere('email', 'like', $like);
            })
            ->orderBy('name')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(static fn (Customer $customer): array => [
                'title' => $customer->name,
                'subtitle' => $customer->mobile ?: ($customer->email ?: 'Customer'),
                'url' => route('customers.index', ['view_customer' => $customer->id]),
                'icon' => 'users',
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{title: string, subtitle: string, url: string, icon: string}>
     */
    private function parts(User $user, string $like): array
    {
        if (! Gate::forUser($user)->allows('viewAny', Part::class)) {
            return [];
        }

        return Part::query()
            ->where(static function ($query) use ($like): void {
                $query->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('barcode', 'like', $like)
                    ->orWhere('compatible_model', 'like', $like);
            })
            ->orderBy('name')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(static fn (Part $part): array => [
                'title' => $part->name,
                'subtitle' => $part->code.' · '.$part->stock_quantity.' in stock',
                'url' => route('parts.index', ['q' => $part->code]),
                'icon' => 'package',
            ])
            ->values()
            ->all();
    }

    /**
     * The counter (cashier) workspace has no inquiries page, so cashiers do not get inquiry results.
     *
     * @return list<array{title: string, subtitle: string, url: string, icon: string}>
     */
    private function inquiries(User $user, string $like): array
    {
        if ($user->isCashier() || ! $user->hasModuleAccess('Inquiries')) {
            return [];
        }

        return Inquiry::query()
            ->where(static function ($query) use ($like): void {
                $query->where('reference_number', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('device_model', 'like', $like);
            })
            ->latest('id')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(static fn (Inquiry $inquiry): array => [
                'title' => $inquiry->reference_number.' · '.$inquiry->customer_name,
                'subtitle' => trim($inquiry->device_brand.' '.$inquiry->device_model).' · '.$inquiry->issue_category,
                'url' => route('inquiries.index', ['inquiry' => $inquiry->id]),
                'icon' => 'message-square',
            ])
            ->values()
            ->all();
    }
}
