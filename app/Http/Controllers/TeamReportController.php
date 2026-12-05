<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\RepairTicket;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ReportAnalyticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeamReportController extends Controller
{
    private const REPORT_GROUPS = [
        'Workshop' => ['Repairs', 'Technician performance'],
        'Inventory' => [
            'Inventory', 'Low-stock parts', 'Stock movements', 'Parts usage per repair',
            'Best-selling parts', 'Damaged & returned parts', 'Inventory valuation', 'Cost & selling prices',
        ],
        'Business' => ['Income', 'Customers', 'Analytics'],
    ];

    public function __construct(
        public ReportAnalyticsService $reportAnalyticsService,
        public AuditService $auditService,
    ) {}

    public function technicians(Request $request): View
    {
        abort_unless($request->user()->hasModuleAccess('Technicians'), 403);

        $tab = (string) $request->query('tab', 'Profiles and workload');
        $validTabs = ['Profiles and workload', 'Assigned jobs', 'Performance reports'];
        if (! in_array($tab, $validTabs, true)) {
            $tab = 'Profiles and workload';
        }

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $technicians = User::query()
            ->where('role', 'Technician')
            ->with(['assignedRepairs.device'])
            ->orderBy('name')
            ->get();

        $allOpenTickets = RepairTicket::query()
            ->with(['device', 'technician'])
            ->whereNotIn('status', [
                RepairTicket::STATUS_RELEASED,
                RepairTicket::STATUS_ESTIMATE_DECLINED,
                RepairTicket::STATUS_CANCELLED,
                RepairTicket::STATUS_UNREPAIRABLE,
                'Completed',
                'Declined / Closed',
            ])
            ->get();

        $assignedCount = $allOpenTickets->whereNotNull('technician_id')->count();
        $unassignedCount = $allOpenTickets->whereNull('technician_id')->count();

        $filteredTechs = $searchLower === ''
            ? $technicians
            : $technicians->filter(
                static fn (User $t): bool => str_contains(mb_strtolower($t->name.' '.($t->specialty ?? '').' '.($t->contact_number ?? '')), $searchLower)
            )->values();

        $assignedJobs = $allOpenTickets->whereNotNull('technician_id')->values();
        if ($searchLower !== '') {
            $assignedJobs = $assignedJobs->filter(
                static fn (RepairTicket $tk): bool => str_contains(
                    mb_strtolower($tk->ticket_number.' '.($tk->device?->brand_model ?? '').' '.($tk->technician?->name ?? '').' '.$tk->status),
                    $searchLower
                )
            )->values();
        }

        $viewTechId = $request->query('view_tech');
        $selectedTech = $viewTechId
            ? User::query()->where('role', 'Technician')->with(['assignedRepairs.device'])->find($viewTechId)
            : null;

        $selectedTechActivity = collect();
        if ($selectedTech) {
            $firstName = explode(' ', $selectedTech->name)[0];
            $selectedTechActivity = AuditLog::query()
                ->where('category', 'user')
                ->where('action_text', 'like', "%{$firstName}%")
                ->latest('id')
                ->limit(5)
                ->get();
        }

        return view('staff.technicians', [
            'tab' => $tab,
            'tabs' => $validTabs,
            'technicians' => $filteredTechs,
            'totalTechnicians' => $technicians->count(),
            'assignedCount' => $assignedCount,
            'unassignedCount' => $unassignedCount,
            'assignedJobs' => $assignedJobs,
            'selectedTech' => $selectedTech,
            'selectedTechActivity' => $selectedTechActivity,
            'search' => $search,
        ]);
    }

    public function storeTechnician(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'contact_number' => ['nullable', 'string', 'max:100'],
            'specialty' => ['nullable', 'string', 'max:255'],
        ]);

        $email = $validated['email'] ?? (Str::slug($validated['name'], '.').'.'.random_int(10, 99).'@irepair.com');

        $tech = User::query()->create([
            'name' => trim($validated['name']),
            'email' => $email,
            'role' => 'Technician',
            'contact_number' => trim((string) ($validated['contact_number'] ?? '')) ?: null,
            'specialty' => trim((string) ($validated['specialty'] ?? '')) ?: 'General Repair',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->auditService->log('user', "Technician {$tech->name} was added.", user: $request->user());

        return redirect()
            ->route('technicians.index')
            ->with('status_message', "Technician {$tech->name} added.");
    }

    public function updateTechnician(Request $request, User $technician): RedirectResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);
        abort_unless($technician->role === 'Technician', 404);

        $validated = $request->validate([
            'contact_number' => ['nullable', 'string', 'max:100'],
            'specialty' => ['nullable', 'string', 'max:255'],
        ]);

        $technician->update([
            'contact_number' => trim((string) ($validated['contact_number'] ?? '')) ?: null,
            'specialty' => trim((string) ($validated['specialty'] ?? '')) ?: null,
        ]);

        $this->auditService->log('user', "Technician {$technician->name} was updated.", user: $request->user());

        return redirect()
            ->route('technicians.index', ['view_tech' => $technician->id])
            ->with('status_message', "Updated {$technician->name}.");
    }

    public function reports(Request $request): View
    {
        abort_unless($request->user()->hasModuleAccess('Reports'), 403);

        [$tab, $period, $search] = $this->reportFilters($request);
        $reportData = $this->reportAnalyticsService->buildReportTab($tab, $period);
        $totalRows = count($reportData['rows']);
        $reportData['rows'] = $this->filterReportRows($reportData['rows'], $search);

        $csvPreview = $this->reportAnalyticsService->toCsv($reportData['heads'], $reportData['rows']);
        $incomeSeries = $tab === 'Income' ? $this->reportAnalyticsService->getIncomeSeries($period) : [];

        return view('staff.reports', [
            'tab' => $tab,
            'reportGroups' => self::REPORT_GROUPS,
            'period' => $period,
            'reportData' => $reportData,
            'incomeSeries' => $incomeSeries,
            'totalRows' => $totalRows,
            'csvPreview' => $csvPreview,
            'search' => $search,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        abort_unless($request->user()->hasModuleAccess('Reports'), 403);

        [$tab, $period, $search] = $this->reportFilters($request);
        $reportData = $this->reportAnalyticsService->buildReportTab($tab, $period);
        $reportData['rows'] = $this->filterReportRows($reportData['rows'], $search);

        $csv = $this->reportAnalyticsService->toCsv($reportData['heads'], $reportData['rows']);
        $filename = 'irepair-'.Str::slug($tab).'-'.now()->format('Ymd').'.csv';

        $this->auditService->log(
            category: 'system',
            actionText: "Exported {$tab} report CSV (".count($reportData['rows']).' rows'.($search !== '' ? ", filter: {$search}" : '').').',
            user: $request->user(),
        );

        return response()->streamDownload(static function () use ($csv): void {
            echo $csv;
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{string, string, string} */
    private function reportFilters(Request $request): array
    {
        $tab = $request->query('tab');
        $period = $request->query('period');

        return [
            in_array($tab, array_merge(...array_values(self::REPORT_GROUPS)), true) ? $tab : 'Repairs',
            in_array($period, ['ytd', '6m', '3m'], true) ? $period : 'ytd',
            trim($request->string('q')->toString()),
        ];
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<list<string>>
     */
    private function filterReportRows(array $rows, string $search): array
    {
        if ($search === '') {
            return $rows;
        }

        $needle = mb_strtolower($search);

        return array_values(array_filter($rows, static fn (array $row): bool => str_contains(mb_strtolower(implode(' ', $row)), $needle)));
    }
}
