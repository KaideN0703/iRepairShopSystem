<?php

namespace App\Http\Controllers;

use App\Models\ShopSetting;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\WarrantyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WarrantyController extends Controller
{
    public function __construct(
        public WarrantyService $warrantyService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Warranty::class);

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $allWarranties = Warranty::query()
            ->with(['repairTicket', 'customer'])
            ->latest('id')
            ->get();

        $coveredCount = $allWarranties->filter(static fn (Warranty $w): bool => $w->statusLabel() !== 'Expired')->count();
        $expiringSoonCount = $allWarranties->filter(static fn (Warranty $w): bool => $w->statusLabel() === 'Expiring soon')->count();

        $claims = WarrantyClaim::query()
            ->with(['repairTicket', 'customer'])
            ->latest('id')
            ->get();

        $openClaimsCount = $claims->where('status', 'Open')->count();

        $filteredWarranties = $searchLower === ''
            ? $allWarranties
            : $allWarranties->filter(static function (Warranty $w) use ($searchLower): bool {
                $hay = mb_strtolower(($w->repairTicket?->ticket_number ?? '').' '.($w->customer?->name ?? '').' '.$w->parts_covered);

                return str_contains($hay, $searchLower);
            })->values();

        $warrantyDays = (int) ShopSetting::getValue('warranty_days', 90);

        return view('staff.warranty', [
            'warranties' => $filteredWarranties,
            'allWarranties' => $allWarranties,
            'claims' => $claims,
            'coveredCount' => $coveredCount,
            'expiringSoonCount' => $expiringSoonCount,
            'openClaimsCount' => $openClaimsCount,
            'warrantyDays' => $warrantyDays,
            'search' => $search,
        ]);
    }

    public function storeClaim(Request $request): RedirectResponse
    {
        Gate::authorize('create', Warranty::class);

        $validated = $request->validate([
            'warranty_id' => ['required', 'integer', 'exists:warranties,id'],
            'issue_description' => ['required', 'string', 'max:2000'],
        ], [
            'issue_description.required' => 'Describe the problem with the repair.',
        ]);

        $warranty = Warranty::query()->findOrFail($validated['warranty_id']);
        $claim = $this->warrantyService->fileClaim($warranty, $validated['issue_description'], $request->user());

        return redirect()
            ->route('warranty.index')
            ->with('status_message', "Warranty claim {$claim->claim_number} filed.");
    }

    public function toggleClaim(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        $claim->loadMissing('warranty');
        Gate::authorize('update', $claim->warranty);

        $updated = $this->warrantyService->toggleClaimStatus($claim, $request->user());

        return redirect()
            ->route('warranty.index')
            ->with('status_message', "Claim {$updated->claim_number} marked {$updated->status}.");
    }
}
