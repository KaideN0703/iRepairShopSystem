<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Device;
use App\Models\DeviceRepairHistory;
use App\Models\Inquiry;
use App\Models\InquiryStatusHistory;
use App\Models\Part;
use App\Models\RepairAssignment;
use App\Models\RepairOrder;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\RepairTicketDevice;
use App\Models\RepairTicketPart;
use App\Models\RepairTicketPhoto;
use App\Models\User;
use App\Services\CustomerPortalService;
use App\Services\EmailService;
use App\Services\InquiryService;
use App\Services\PhilippineAddressService;
use App\Services\QrCodeService;
use App\Services\RepairOrderService;
use App\Services\RepairTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RepairTicketController extends Controller
{
    public function __construct(
        public RepairTicketService $repairTicketService,
        public RepairOrderService $repairOrderService,
        public QrCodeService $qrCodeService,
        public EmailService $emailService,
        public InquiryService $inquiryService,
        public PhilippineAddressService $addressService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', RepairTicket::class);

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);
        $statusFilter = trim((string) $request->query('status', ''));
        $scope = trim((string) $request->query('scope', ''));
        $technicianFilter = $request->query('technician');

        $query = RepairTicket::query()
            ->with(['repairOrder', 'customer', 'device', 'ticketDevices.device', 'receivedBy', 'diagnosedBy', 'technician', 'invoice', 'latestQuotation', 'previousRepairHistory'])
            ->latest('id');

        if ($user->isTechnician()) {
            if ($scope === 'diagnoses') {
                $query->where(static function ($q) use ($user): void {
                    $q->whereNull('technician_id')
                        ->orWhere('received_by_user_id', $user->id)
                        ->orWhere('diagnosed_by_user_id', $user->id);
                })->whereIn('status', [
                    RepairTicket::STATUS_RECEIVED,
                    RepairTicket::STATUS_DIAGNOSING,
                    RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                    'Pending Diagnosis',
                    'Awaiting Approval',
                ]);
            } elseif ($scope === 'claimable') {
                $query->whereNull('technician_id')
                    ->where('status', RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT)
                    ->where('quotation_status', 'Approved')
                    ->whereDoesntHave('latestQuotation', fn ($quotation) => $quotation->where('approval_status', 'Pending'));
            } elseif ($scope === 'assigned') {
                $query->where('technician_id', $user->id)
                    ->whereNotIn('status', [
                        RepairTicket::STATUS_RELEASED,
                        RepairTicket::STATUS_ESTIMATE_DECLINED,
                        RepairTicket::STATUS_CANCELLED,
                        'Declined / Closed',
                    ]);
            } else {
                $query->where(static function ($q) use ($user): void {
                    $q->whereNull('technician_id')
                        ->orWhere('technician_id', $user->id)
                        ->orWhere('received_by_user_id', $user->id)
                        ->orWhere('diagnosed_by_user_id', $user->id);
                });
            }
        } elseif (is_numeric($technicianFilter)) {
            $query->where('technician_id', (int) $technicianFilter);
        }

        $closedStatuses = [
            RepairTicket::STATUS_RELEASED, RepairTicket::STATUS_ESTIMATE_DECLINED,
            RepairTicket::STATUS_CANCELLED, RepairTicket::STATUS_UNREPAIRABLE, 'Declined / Closed',
        ];
        $diagnosisStatuses = array_keys(array_intersect(RepairTicket::GROUP_MAP, [RepairTicket::STATUS_RECEIVED, RepairTicket::STATUS_DIAGNOSING]));
        $ongoingStatuses = array_keys(array_intersect(RepairTicket::GROUP_MAP, [RepairTicket::STATUS_ASSIGNED, RepairTicket::STATUS_IN_PROGRESS, RepairTicket::STATUS_QUALITY_CHECK, RepairTicket::STATUS_ON_HOLD]));
        $totals = (clone $query)->withoutEagerLoads()->reorder()->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')->pluck('total', 'status');
        $receivedOrDiagCount = $totals->only($diagnosisStatuses)->sum();
        $awaitingApprovalCount = $totals->only(array_keys(RepairTicket::GROUP_MAP, RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL, true))->sum();
        $awaitingAssignmentCount = $totals->get(RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, 0);
        $inProgressCount = $totals->only($ongoingStatuses)->sum();
        $readyCount = $totals->only(array_keys(RepairTicket::GROUP_MAP, RepairTicket::STATUS_READY_FOR_PICKUP, true))->sum();
        $unassignedCount = (clone $query)->whereNull('technician_id')->whereNotIn('status', $closedStatuses)->count();

        match ($statusFilter) {
            '' => null,
            'history' => $query->whereIn('status', $closedStatuses),
            'unassigned' => $query->whereNull('technician_id')->whereNotIn('status', $closedStatuses),
            'diagnosis' => $query->whereIn('status', $diagnosisStatuses),
            'ongoing' => $query->whereIn('status', $ongoingStatuses),
            default => $query->whereIn('status', array_unique([$statusFilter, ...array_keys(RepairTicket::GROUP_MAP, $statusFilter, true)])),
        };

        if ($searchLower !== '') {
            $pattern = '%'.$searchLower.'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(ticket_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(status) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(quotation_status) LIKE ?', [$pattern])
                    ->orWhereHas('repairOrder', fn ($order) => $order->whereRaw('LOWER(reference_number) LIKE ?', [$pattern]))
                    ->orWhereHas('customer', fn ($customer) => $customer->whereRaw('LOWER(name) LIKE ?', [$pattern]))
                    ->orWhereHas('device', fn ($device) => $device->whereRaw('LOWER(brand_model) LIKE ?', [$pattern]))
                    ->orWhereHas('technician', fn ($technician) => $technician->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            });
        }

        $technicians = ($user->isManager() || $user->isAdministrator())
            ? User::query()->where('role', 'Technician')->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        $filteredTechnician = is_numeric($technicianFilter)
            ? User::query()->where('role', 'Technician')->find((int) $technicianFilter)
            : null;

        return view('staff.repairs', [
            'tickets' => $query->paginate(25)->withQueryString(),
            'totalCount' => $totals->sum(),
            'openCount' => $totals->except($closedStatuses)->sum(),
            'pendingDiagCount' => $receivedOrDiagCount,
            'awaitingApprovalCount' => $awaitingApprovalCount,
            'awaitingAssignmentCount' => $awaitingAssignmentCount,
            'inProgressCount' => $inProgressCount,
            'readyCount' => $readyCount,
            'unassignedCount' => $unassignedCount,
            'statusFilter' => $statusFilter,
            'scope' => $scope,
            'search' => $search,
            'technicians' => $technicians,
            'filteredTechnician' => $filteredTechnician,
        ]);
    }

    public function devices(Request $request): View
    {
        Gate::authorize('viewAny', RepairTicket::class);

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $devicesQuery = Device::query()
            ->with(['customer', 'repairTickets', 'repairHistories'])
            ->latest('id');

        if ($user->isTechnician()) {
            $devicesQuery->whereHas('repairTickets', static function ($q) use ($user): void {
                $q->whereNull('technician_id')
                    ->orWhere('technician_id', $user->id)
                    ->orWhere('received_by_user_id', $user->id)
                    ->orWhere('diagnosed_by_user_id', $user->id);
            });
        }

        $devices = $devicesQuery->get();

        $rows = $devices->map(static function (Device $device) use ($user): array {
            $visibleTickets = $user->isTechnician()
                ? $device->repairTickets->filter(static fn (RepairTicket $t): bool => $t->technician_id === null || $t->technician_id === $user->id || $t->received_by_user_id === $user->id || $t->diagnosed_by_user_id === $user->id)
                : $device->repairTickets;

            $latestTicket = $visibleTickets->sortByDesc('id')->first();

            return [
                'device' => $device,
                'owner' => $device->customer?->name ?? '-',
                'serial' => $device->serial_imei ?: 'Not recorded',
                'accessories' => $device->accessories ?: 'None',
                'repairs_count' => $visibleTickets->count(),
                'previous_history_count' => $device->repairHistories->where('has_previous_repair', 'yes')->count(),
                'latest_ticket' => $latestTicket,
            ];
        });

        $repairedMultiple = $rows->filter(static fn (array $r): bool => $r['repairs_count'] > 1 || $r['previous_history_count'] > 0)->count();
        $withAccessories = $rows->filter(static fn (array $r): bool => $r['accessories'] !== 'None')->count();
        $totalDevices = $rows->count();

        if ($searchLower !== '') {
            $rows = $rows->filter(static function (array $r) use ($searchLower): bool {
                $hay = mb_strtolower(
                    $r['device']->brand_model.' '.$r['owner'].' '.$r['serial'].' '.$r['accessories'].' '.($r['latest_ticket']?->ticket_number ?? '')
                );

                return str_contains($hay, $searchLower);
            })->values();
        }

        return view('staff.devices', [
            'deviceRows' => $rows,
            'totalDevices' => $totalDevices,
            'repairedMultiple' => $repairedMultiple,
            'withAccessories' => $withAccessories,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', RepairTicket::class);

        $registeredParam = trim((string) $request->query('registered', ''));
        $registeredTickets = collect();

        if ($registeredParam !== '') {
            $ticketsQuery = RepairTicket::query()
                ->with(['repairOrder', 'customer.addresses', 'device', 'ticketDevices.device', 'previousRepairHistory', 'receivedBy'])
                ->where(function ($query) use ($registeredParam): void {
                    $query->whereHas('repairOrder', fn ($orderQuery) => $orderQuery->where('reference_number', $registeredParam))
                        ->orWhere('ticket_number', $registeredParam);
                });

            if ($request->user()->isTechnician()) {
                $user = $request->user();
                $ticketsQuery->where(static function ($q) use ($user): void {
                    $q->whereNull('technician_id')
                        ->orWhere('received_by_user_id', $user->id)
                        ->orWhere('diagnosed_by_user_id', $user->id)
                        ->orWhere('technician_id', $user->id);
                });
            }

            $registeredTickets = $ticketsQuery->get();
        }

        $prefillCustomerId = $request->old('customer_id') ?: $request->query('customer_id');
        $prefillCustomer = is_numeric($prefillCustomerId)
            ? Customer::query()->with($this->intakeCustomerRelations())->find((int) $prefillCustomerId)
            : null;

        $inquiryId = $request->query('inquiry_id');
        $prefillInquiry = is_numeric($inquiryId)
            ? Inquiry::query()->with([
                'customer.region:id,psgc_code,name,short_name',
                'customer.province:id,psgc_code,name,region_id',
                'customer.cityMunicipality:id,psgc_code,name,is_independent,region_id,province_id',
                'customer.barangay:id,psgc_code,name,city_municipality_id',
                'customer.devices:id,customer_id,type,brand_model,serial_imei,accessories',
                'customer.addresses:id,customer_id,label,address,is_primary',
            ])->find((int) $inquiryId)
            : null;

        if ($prefillInquiry && ! $prefillInquiry->isConverted() && $prefillCustomer === null && $prefillInquiry->customer) {
            $prefillCustomer = $prefillInquiry->customer;
        }

        if ($prefillInquiry && $prefillInquiry->isConverted()) {
            $prefillInquiry = null;
        }

        $oldInput = (array) $request->session()->getOldInput();
        $hasOldAddressInput = ! empty($oldInput['region_id'])
            || ! empty($oldInput['city_municipality_id'])
            || ! empty($oldInput['barangay_id'])
            || ! empty($oldInput['street_address'])
            || ! empty($oldInput['address']);

        $initialAddress = $hasOldAddressInput
            ? $this->addressService->buildInitialPayloadFromOldInput($oldInput)
            : ($prefillCustomer?->structuredAddressPayload() ?? []);

        return view('staff.intake', [
            'intakeKey' => (string) Str::uuid(),
            'registeredTickets' => $registeredTickets,
            'prefillCustomer' => $prefillCustomer,
            'prefillInquiry' => $prefillInquiry,
            'initialAddress' => $initialAddress,
            'portalUrl' => route('portal.track'),
            'portalQr' => $this->qrCodeService->generateSvg(route('portal.track')),
        ]);
    }

    public function intakeCustomers(Request $request): JsonResponse
    {
        Gate::authorize('create', RepairTicket::class);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $search = mb_strtolower(trim($data['q'] ?? ''));

        $customers = Customer::query()->with($this->intakeCustomerRelations())
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $pattern = '%'.$search.'%';
                $query->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$pattern])
                    ->orWhere('mobile', 'like', $pattern);
                if (ctype_digit($search)) {
                    $query->orWhere('id', $search);
                }
            }))
            ->orderBy('name')->limit(50)->get();

        return response()->json($customers)->header('Cache-Control', 'private, no-store');
    }

    /** @return list<string> */
    private function intakeCustomerRelations(): array
    {
        return [
            'region:id,psgc_code,name,short_name',
            'province:id,psgc_code,name,region_id',
            'cityMunicipality:id,psgc_code,name,is_independent,region_id,province_id',
            'barangay:id,psgc_code,name,city_municipality_id',
            'devices:id,customer_id,type,brand_model,serial_imei,accessories',
            'addresses:id,customer_id,label,address,is_primary',
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', RepairTicket::class);

        $validated = $request->validate([
            'inquiry_id' => ['nullable', 'integer', 'exists:inquiries,id'],
            'intake_key' => ['nullable', 'uuid'],
            'customer_mode' => ['required', 'in:new,existing'],
            'customer_id' => ['required_if:customer_mode,existing', 'nullable', 'integer', 'exists:customers,id'],
            'name' => ['required_if:customer_mode,new', 'nullable', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'regex:/\d{4}/', 'max:40'],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['required_without_all:addresses,region_id,city_municipality_id,barangay_id,municipality_city,barangay', 'nullable', 'string', 'max:500'],
            'region_id' => ['nullable', 'integer'],
            'province_id' => ['nullable', 'integer'],
            'city_municipality_id' => ['nullable', 'integer'],
            'barangay_id' => ['nullable', 'integer'],
            'street_address' => ['nullable', 'string', 'max:255'],
            'municipality_city' => ['nullable', 'string', 'max:180'],
            'barangay' => ['nullable', 'string', 'max:180'],
            'addresses' => ['nullable', 'array', 'min:1'],
            'addresses.*.label' => ['nullable', 'string', 'max:60'],
            'addresses.*.address' => ['required_with:addresses', 'string', 'max:500'],
            'addresses.*.is_primary' => ['nullable', 'boolean'],
            'primary_address_index' => ['nullable', 'integer', 'min:0'],
            'technician_id' => ['nullable', 'integer', 'exists:users,id'],
            'estimate_agreed' => ['nullable', 'boolean'],
            'devices' => ['required', 'array', 'min:1', 'max:25'],
            'devices.*.existing_device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'devices.*.type' => ['required', 'string', 'in:'.implode(',', Device::TYPES)],
            'devices.*.brand_model' => ['required', 'string', 'max:255'],
            'devices.*.serial_imei' => ['nullable', 'string', 'max:120'],
            'devices.*.accessories' => ['nullable', 'string', 'max:255'],
            'devices.*.color' => ['nullable', 'string', 'max:80'],
            'devices.*.intake_notes' => ['nullable', 'string', 'max:2000'],
            'devices.*.problem_description' => ['required', 'string', 'max:2000'],
            'devices.*.physical_condition' => ['nullable', 'string', 'max:2000'],
            'devices.*.agreed_estimate' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'devices.*.estimate_agreed' => ['nullable', 'boolean'],
            'devices.*.photo' => ['nullable', 'image', 'max:5120'],
            'devices.*.has_previous_repair' => ['nullable', 'string', 'in:'.implode(',', DeviceRepairHistory::ANSWERS)],
            'devices.*.previous_problem' => ['nullable', 'string', 'max:1000'],
            'devices.*.previous_repair_performed' => ['nullable', 'string', 'max:1000'],
            'devices.*.previous_repair_date' => ['nullable', 'string', 'max:100'],
            'devices.*.previous_repair_provider' => ['nullable', 'string', 'max:255'],
            'devices.*.is_same_problem' => ['nullable', 'string', 'in:'.implode(',', DeviceRepairHistory::ANSWERS)],
            'devices.*.additional_info' => ['nullable', 'string', 'max:2000'],
        ], [
            'customer_id.required_if' => 'Select an existing customer or switch to Register new customer.',
            'customer_id.exists' => 'The selected customer could not be found. Please select an existing customer again.',
            'name.required_if' => 'Enter the new customer\'s full name, or switch to Search existing customer.',
            'mobile.regex' => 'Enter a mobile number with at least 4 digits.',
            'email.required' => 'Enter the customer\'s email address for repair updates and receipts.',
            'address.required_without_all' => 'Select the customer\'s region, city/municipality, and barangay.',
            'devices.*.brand_model.required' => 'Enter the brand and model for each device.',
            'devices.*.problem_description.required' => 'Describe what is wrong for each device.',
        ]);

        $resolvedPsgc = $this->addressService->validateAndResolve($validated);

        $composedAddress = implode(', ', array_filter([
            trim((string) ($validated['barangay'] ?? '')),
            trim((string) ($validated['municipality_city'] ?? '')),
        ], static fn (string $v): bool => $v !== ''));

        $resolvedAddress = $resolvedPsgc['has_structured']
            ? (string) ($resolvedPsgc['formatted_address'] ?? '')
            : ($composedAddress !== ''
                ? $composedAddress
                : trim((string) ($validated['address'] ?? '')));

        $addressesPayload = [];
        $primaryIdx = isset($validated['primary_address_index']) ? (int) $validated['primary_address_index'] : 0;
        if (! $resolvedPsgc['has_structured'] && ! empty($validated['addresses']) && is_array($validated['addresses'])) {
            foreach (array_values($validated['addresses']) as $aIdx => $addrRow) {
                $addressesPayload[] = [
                    'label' => $addrRow['label'] ?? 'Home',
                    'address' => $addrRow['address'],
                    'is_primary' => $aIdx === $primaryIdx || (bool) ($addrRow['is_primary'] ?? false),
                ];
            }
        }

        if ($resolvedAddress === '' && $addressesPayload === []) {
            throw ValidationException::withMessages([
                'address' => 'Select the customer\'s region, city/municipality, and barangay.',
            ]);
        }

        $devicesPayload = [];
        foreach ($validated['devices'] as $index => $dev) {
            $dev['photo'] = $request->file("devices.{$index}.photo");
            $devicesPayload[] = $dev;
        }

        $inquiryId = $validated['inquiry_id'] ?? null;
        $convertedInquiry = null;
        $intakeKey = isset($validated['intake_key'])
            ? hash('sha256', $request->user()->id.':'.$validated['intake_key'])
            : null;

        try {
            $created = DB::transaction(function () use ($validated, $resolvedPsgc, $resolvedAddress, $addressesPayload, $devicesPayload, $request, $inquiryId, $intakeKey, &$convertedInquiry): array {
                if ($intakeKey !== null && ($existingOrder = RepairOrder::query()->where('intake_key', $intakeKey)->first())) {
                    return $existingOrder->jobs->all();
                }
                $lockedInquiry = null;
                if ($inquiryId !== null) {
                    $lockedInquiry = Inquiry::query()->lockForUpdate()->findOrFail($inquiryId);
                    if ($lockedInquiry->isConverted()) {
                        throw ValidationException::withMessages([
                            'inquiry_id' => "Inquiry {$lockedInquiry->reference_number} has already been converted to an official repair ticket.",
                        ]);
                    }
                }

                $tickets = $this->repairTicketService->registerIntake(
                    customerData: [
                        'mode' => $validated['customer_mode'],
                        'customer_id' => $validated['customer_id'] ?? null,
                        'name' => (string) ($validated['name'] ?? ''),
                        'mobile' => $validated['mobile'],
                        'email' => $validated['email'] ?? null,
                        'address' => $resolvedAddress !== '' ? $resolvedAddress : null,
                        'has_structured_address' => $resolvedPsgc['has_structured'],
                        'region_id' => $resolvedPsgc['region_id'],
                        'province_id' => $resolvedPsgc['province_id'],
                        'city_municipality_id' => $resolvedPsgc['city_municipality_id'],
                        'barangay_id' => $resolvedPsgc['barangay_id'],
                        'street_address' => $resolvedPsgc['street_address'],
                        'address_needs_review' => $resolvedPsgc['address_needs_review'],
                        'addresses' => $addressesPayload,
                    ],
                    devicesData: $devicesPayload,
                    technicianId: null,
                    estimateAgreed: $request->boolean('estimate_agreed'),
                    actor: $request->user(),
                    intakeKey: $intakeKey,
                    notifyIntake: $inquiryId === null,
                );

                if ($lockedInquiry !== null && isset($tickets[0])) {
                    $firstTicket = $tickets[0];
                    $previousStatus = $lockedInquiry->status;

                    if ($lockedInquiry->attachment_path) {
                        $this->repairTicketService->attachLocalFileAsPhoto(
                            ticket: $firstTicket,
                            localStoragePath: $lockedInquiry->attachment_path,
                            actor: $request->user(),
                            stage: 'before_front',
                            caption: "Condition photo from inquiry {$lockedInquiry->reference_number}",
                        );
                    }

                    $lockedInquiry->update([
                        'customer_id' => $firstTicket->customer_id,
                        'converted_repair_id' => $firstTicket->id,
                        'status' => Inquiry::STATUS_CONVERTED_TO_REPAIR,
                        'last_activity_at' => now(),
                    ]);

                    InquiryStatusHistory::query()->create([
                        'inquiry_id' => $lockedInquiry->id,
                        'previous_status' => $previousStatus,
                        'new_status' => Inquiry::STATUS_CONVERTED_TO_REPAIR,
                        'changed_by' => $request->user()->id,
                        'note' => "Converted to official repair ticket {$firstTicket->ticket_number}.",
                    ]);

                    $convertedInquiry = $lockedInquiry->fresh();
                }

                return $tickets;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existingOrder = $intakeKey === null ? null : RepairOrder::query()->where('intake_key', $intakeKey)->first();
            if ($existingOrder === null) {
                throw $exception;
            }

            $created = $existingOrder->jobs->all();
        }

        if ($convertedInquiry !== null && isset($created[0])) {
            $this->emailService->sendInquiryConverted(
                $convertedInquiry,
                $created[0],
                $this->inquiryService->conversationUrlFor($convertedInquiry)
            );
        }

        $reference = $created[0]->trackingReference();

        return redirect()
            ->route('repairs.create', ['registered' => $reference])
            ->with('status_message', "Repair order registered: {$reference}.");
    }

    public function quickStore(Request $request): RedirectResponse
    {
        Gate::authorize('create', RepairTicket::class);

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'device_model' => ['required', 'string', 'max:255'],
            'problem_description' => ['nullable', 'string', 'max:1000'],
        ]);

        $ticket = $this->repairTicketService->quickCreate($validated, $request->user());

        return redirect()
            ->route('repairs.show', $ticket)
            ->with('status_message', "Repair {$ticket->ticket_number} received. Ready for diagnosis.");
    }

    public function show(Request $request, RepairTicket $repairTicket): View
    {
        Gate::authorize('view', $repairTicket);

        $repairTicket->load([
            'repairOrder.jobs.device',
            'repairOrder.jobs.ticketDevices.device',
            'repairOrder.jobs.technician',
            'repairOrder.jobs.invoice',
            'repairOrder.jobs.latestQuotation',
            'repairOrder.jobs.approvedQuotation',
            'repairOrder.payments',
            'repairOrder.releases',
            'customer.addresses',
            'device.repairHistories.repairTicket',
            'device.repairTickets.technician',
            'ticketDevices.device.repairHistories.repairTicket',
            'receivedBy',
            'diagnosedBy',
            'technician',
            'completedBy',
            'cancelledBy',
            'releasedBy',
            'assignments.previousTechnician',
            'assignments.assignedTechnician',
            'assignments.assignedBy',
            'previousRepairHistory',
            'quotations.createdBy',
            'quotations.recordedBy',
            'partsUsed.part',
            'photos',
            'logs',
            'messages',
            'invoice.items',
            'invoice.processedBy',
            'warranty.claims',
        ]);

        $order = $repairTicket->repairOrder;
        $orderJobs = $order
            ? ($request->user()->isTechnician()
                ? $order->jobs->filter(static fn (RepairTicket $job): bool => Gate::allows('view', $job))->values()
                : $order->jobs->values())
            : collect([$repairTicket]);
        $orderSummary = $order ? $this->repairOrderService->summary($order) : null;

        $availableParts = Part::query()->orderBy('name')->get();
        $technicians = User::query()
            ->where('role', 'Technician')
            ->where('is_active', true)
            ->withCount(['assignedRepairs as active_repairs_count' => static function ($q): void {
                $q->whereNotIn('status', [
                    RepairTicket::STATUS_RELEASED,
                    RepairTicket::STATUS_ESTIMATE_DECLINED,
                    RepairTicket::STATUS_CANCELLED,
                    'Declined / Closed',
                ]);
            }])
            ->orderBy('name')
            ->get();

        return view('repairs.show', [
            'ticket' => $repairTicket,
            'order' => $order,
            'orderJobs' => $orderJobs,
            'orderSummary' => $orderSummary,
            'availableParts' => $availableParts,
            'technicians' => $technicians,
            'portalUrl' => route('portal.track'),
            'portalQr' => $this->qrCodeService->generateSvg(route('portal.track')),
        ]);
    }

    public function assignmentsIndex(Request $request): View
    {
        abort_unless($request->user()->isManager() || $request->user()->isAdministrator(), 403);

        $tab = trim((string) $request->query('tab', 'awaiting'));
        $validTabs = ['awaiting', 'assigned', 'history'];
        if (! in_array($tab, $validTabs, true)) {
            $tab = 'awaiting';
        }

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $awaitingTickets = RepairTicket::query()
            ->with(['customer', 'device', 'receivedBy', 'diagnosedBy', 'approvedQuotation', 'latestQuotation'])
            ->where('quotation_status', 'Approved')
            ->whereNull('technician_id')
            ->whereNotIn('status', [
                RepairTicket::STATUS_RELEASED,
                RepairTicket::STATUS_ESTIMATE_DECLINED,
                RepairTicket::STATUS_CANCELLED,
                'Declined / Closed',
            ])
            ->latest('id')
            ->get();

        $assignedTickets = RepairTicket::query()
            ->with(['customer', 'device', 'receivedBy', 'diagnosedBy', 'technician', 'approvedQuotation', 'activeAssignment.assignedBy'])
            ->whereNotNull('technician_id')
            ->whereNotIn('status', [
                RepairTicket::STATUS_RELEASED,
                RepairTicket::STATUS_ESTIMATE_DECLINED,
                RepairTicket::STATUS_CANCELLED,
                'Declined / Closed',
            ])
            ->latest('id')
            ->get();

        $assignmentHistory = RepairAssignment::query()
            ->with(['repairTicket.device', 'repairTicket.customer', 'previousTechnician', 'assignedTechnician', 'assignedBy'])
            ->latest('assigned_at')
            ->latest('id')
            ->limit(50)
            ->get();

        $technicians = User::query()
            ->where('role', 'Technician')
            ->where('is_active', true)
            ->withCount(['assignedRepairs as active_repairs_count' => static function ($q): void {
                $q->whereNotIn('status', [
                    RepairTicket::STATUS_RELEASED,
                    RepairTicket::STATUS_ESTIMATE_DECLINED,
                    RepairTicket::STATUS_CANCELLED,
                    'Declined / Closed',
                ]);
            }])
            ->orderBy('active_repairs_count')
            ->orderBy('name')
            ->get();

        if ($searchLower !== '') {
            $filterFn = static fn (RepairTicket $t): bool => str_contains(
                mb_strtolower($t->ticket_number.' '.($t->customer?->name ?? '').' '.($t->device?->brand_model ?? '').' '.($t->technician?->name ?? '')),
                $searchLower
            );
            $awaitingTickets = $awaitingTickets->filter($filterFn)->values();
            $assignedTickets = $assignedTickets->filter($filterFn)->values();
        }

        return view('staff.assignments', [
            'tab' => $tab,
            'search' => $search,
            'awaitingTickets' => $awaitingTickets,
            'assignedTickets' => $assignedTickets,
            'assignmentHistory' => $assignmentHistory,
            'technicians' => $technicians,
        ]);
    }

    public function assignTechnician(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('assignTechnician', $repairTicket);

        $validated = $request->validate([
            'technician_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $assignment = $this->repairTicketService->assignTechnician(
            ticket: $repairTicket,
            technicianId: (int) $validated['technician_id'],
            manager: $request->user(),
            reason: $validated['reason'] ?? null,
        );

        $techName = $assignment->assignedTechnician?->name ?? 'Technician';
        $verb = $assignment->previous_technician_id ? 'reassigned' : 'assigned';

        return back()->with('status_message', "Ticket {$repairTicket->ticket_number} {$verb} to {$techName}.");
    }

    public function claim(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        abort_unless($request->user()->isTechnician() && $request->user()->hasModuleAccess('Repairs'), 403);
        $this->repairTicketService->assignTechnician($repairTicket, $request->user()->id, $request->user(), claim: true);

        return to_route('repairs.show', $repairTicket)->with('status_message', 'Device assigned to you.');
    }

    public function cancel(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('cancel', $repairTicket);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->repairTicketService->cancelTicket(
            ticket: $repairTicket,
            reason: $validated['reason'],
            actor: $request->user(),
        );

        return back()->with('status_message', "Ticket {$repairTicket->ticket_number} has been cancelled.");
    }

    public function quotationDocument(RepairTicket $repairTicket, RepairQuotation $quotation): View
    {
        Gate::authorize('view', $repairTicket);
        abort_unless($quotation->repair_ticket_id === $repairTicket->id, 404);
        $repairTicket->load(['customer', 'device', 'ticketDevices.device', 'repairOrder']);

        return view('repairs.quotation-document', ['ticket' => $repairTicket, 'quotation' => $quotation]);
    }

    public function storeQuotation(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('manageQuotation', $repairTicket);

        $validated = $request->validate([
            'identified_problem' => ['required', 'string', 'max:2000'],
            'recommended_repair' => ['required', 'string', 'max:2000'],
            'parts_summary' => ['nullable', 'string', 'max:1000'],
            'diagnosis_notes' => ['nullable', 'string', 'max:2000'],
            'parts_cost' => ['nullable', 'numeric', 'min:0'],
            'labor_cost' => ['required', 'numeric', 'min:0'],
            'service_fee' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
            'zero_cost_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $quotation = $this->repairTicketService->createQuotation($repairTicket, $validated, $request->user());

        return back()->with(
            'status_message',
            "Estimate v{$quotation->version} submitted (₱".number_format((float) $quotation->estimated_total, 2).'). Awaiting customer approval.'
        );
    }

    public function decideQuotation(Request $request, RepairTicket $repairTicket, RepairQuotation $quotation): RedirectResponse
    {
        Gate::authorize('recordCustomerDecision', $repairTicket);

        $validated = $request->validate([
            'decision' => ['required', 'in:Approved,Declined'],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->repairTicketService->recordQuotationDecision(
            ticket: $repairTicket,
            quotation: $quotation,
            decision: $validated['decision'],
            notes: $validated['decision_notes'] ?? null,
            actor: $request->user(),
            decisionMethod: 'Staff Assisted',
        );

        $msg = $updated->isApproved()
            ? ($repairTicket->fresh()?->technician_id
                ? "Customer approval recorded for Estimate v{$updated->version}. Repair may resume."
                : "Customer approval recorded for Estimate v{$updated->version}. Queued for Manager technician assignment.")
            : "Customer decline recorded for Estimate v{$updated->version}.";

        return back()->with('status_message', $msg);
    }

    public function updateStatus(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_merge(RepairTicket::TECHNICIAN_ALLOWED_STATUSES, [
                'Awaiting Approval',
                'Waiting for parts',
                'Testing',
                'Ready for pickup',
            ]))],
            'note' => ['nullable', 'string', 'max:1000'],
            'notify_customer' => ['nullable', 'boolean'],
            'work_performed' => ['nullable', 'string', 'max:3000'],
            'completion_summary' => ['nullable', 'string', 'max:3000'],
            'completion_notes' => ['nullable', 'string', 'max:3000'],
            'quality_checked' => ['nullable', 'boolean'],
        ], [
            'status.in' => 'Invalid repair status. Note: Device release must be completed by the Cashier after payment.',
        ]);

        $targetStatus = match ($validated['status']) {
            'Awaiting Approval' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
            'Ready for pickup' => RepairTicket::STATUS_READY_FOR_PICKUP,
            default => $validated['status'],
        };

        if (in_array($targetStatus, RepairTicket::ASSIGNMENT_REQUIRED_STATUSES, true)) {
            Gate::authorize('performRepair', $repairTicket);
        } else {
            Gate::authorize('update', $repairTicket);
        }

        $updated = $this->repairTicketService->updateStatus(
            ticket: $repairTicket,
            newStatus: $targetStatus,
            actor: $request->user(),
            note: $validated['note'] ?? null,
            notifyCustomer: $request->boolean('notify_customer', true),
            completionData: [
                'work_performed' => $validated['work_performed'] ?? null,
                'completion_summary' => $validated['completion_summary'] ?? null,
                'completion_notes' => $validated['completion_notes'] ?? null,
                'quality_checked' => $request->boolean('quality_checked'),
            ],
        );

        return back()->with('status_message', "Ticket {$repairTicket->ticket_number} moved to {$updated->status}.");
    }

    public function updateDeviceStatus(Request $request, RepairTicket $repairTicket, RepairTicketDevice $ticketDevice): RedirectResponse
    {
        if ($ticketDevice->repair_ticket_id !== $repairTicket->id || str_starts_with($repairTicket->ticket_number, 'JOB-')) {
            abort(404);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_merge(RepairTicket::TECHNICIAN_ALLOWED_STATUSES, [
                RepairTicket::STATUS_ASSIGNED,
                'Awaiting Approval',
                'Waiting for parts',
                'Testing',
                'Ready for pickup',
            ]))],
            'findings' => ['nullable', 'string', 'max:3000'],
            'work_performed' => ['nullable', 'string', 'max:3000'],
            'note' => ['nullable', 'string', 'max:1000'],
            'notify_customer' => ['nullable', 'boolean'],
        ], [
            'status.in' => 'Invalid device repair status.',
        ]);

        $targetStatus = match ($validated['status']) {
            'Awaiting Approval' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
            'Ready for pickup' => RepairTicket::STATUS_READY_FOR_PICKUP,
            default => $validated['status'],
        };

        if (in_array($targetStatus, RepairTicket::ASSIGNMENT_REQUIRED_STATUSES, true)) {
            Gate::authorize('performRepair', $repairTicket);
        } else {
            Gate::authorize('update', $repairTicket);
        }

        $updatedDevice = $this->repairTicketService->updateDeviceStatus(
            ticket: $repairTicket,
            ticketDevice: $ticketDevice,
            newStatus: $targetStatus,
            actor: $request->user(),
            findings: $validated['findings'] ?? null,
            workPerformed: $validated['work_performed'] ?? null,
            note: $validated['note'] ?? null,
            notifyCustomer: $request->boolean('notify_customer', true),
        );

        $deviceLabel = $updatedDevice->device?->brand_model ?? 'Device';

        return back()->with('status_message', "{$deviceLabel} on {$repairTicket->ticket_number} updated to {$updatedDevice->status}.");
    }

    public function updateDetails(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('update', $repairTicket);

        $validated = $request->validate([
            'due_label' => ['nullable', 'string', 'max:80'],
            'due_date' => ['nullable', 'date'],
            'physical_condition' => ['nullable', 'string', 'max:2000'],
            'powers_on' => ['nullable', 'boolean'],
            'accessories_received' => ['nullable', 'boolean'],
            'sim_sd_removed' => ['nullable', 'boolean'],
            'backup_offered' => ['nullable', 'boolean'],
            'findings' => ['nullable', 'string', 'max:3000'],
            'customer_explanation' => ['nullable', 'string', 'max:3000'],
            'recommended_repair' => ['nullable', 'string', 'max:3000'],
            'technician_remarks' => ['nullable', 'string', 'max:3000'],
            'completion_summary' => ['nullable', 'string', 'max:3000'],
            'work_performed' => ['nullable', 'string', 'max:3000'],
            'completion_notes' => ['nullable', 'string', 'max:3000'],
            'labor_cost' => ['nullable', 'numeric', 'min:0'],
            'service_fee' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
        ]);

        if ($request->has('inspection_form')) {
            $validated['powers_on'] = $request->boolean('powers_on');
            $validated['accessories_received'] = $request->boolean('accessories_received');
            $validated['sim_sd_removed'] = $request->boolean('sim_sd_removed');
            $validated['backup_offered'] = $request->boolean('backup_offered');
        }

        $this->repairTicketService->updateDetails($repairTicket, $validated, $request->user());

        return back()->with('status_message', "Saved inspection and diagnosis for {$repairTicket->ticket_number}.");
    }

    public function attachPart(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('performRepair', $repairTicket);

        $validated = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'operation_key' => ['nullable', 'uuid'],
        ]);

        $part = Part::query()->findOrFail($validated['part_id']);
        $this->repairTicketService->attachPart(
            ticket: $repairTicket,
            part: $part,
            quantity: (int) ($validated['quantity'] ?? 1),
            actor: $request->user(),
            operationKey: isset($validated['operation_key']) ? $this->stockOperationKey($repairTicket, $request->user(), $validated['operation_key']) : null,
        );

        return back()->with('status_message', "Added {$part->name} to {$repairTicket->ticket_number}.");
    }

    public function removePart(Request $request, RepairTicket $repairTicket, RepairTicketPart $ticketPart): RedirectResponse
    {
        Gate::authorize('performRepair', $repairTicket);

        if ($ticketPart->repair_ticket_id !== $repairTicket->id) {
            abort(404);
        }

        $reason = trim((string) $request->input('reason', '')) ?: null;
        $this->repairTicketService->removePart($repairTicket, $ticketPart, $request->user(), $reason);

        return back()->with('status_message', 'Part removed and returned to stock.');
    }

    public function reportDamagedPart(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('performRepair', $repairTicket);

        $validated = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'operation_key' => ['nullable', 'uuid'],
            'reason' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $part = Part::query()->findOrFail($validated['part_id']);
        $this->repairTicketService->reportDamagedPart(
            ticket: $repairTicket,
            part: $part,
            quantity: (int) ($validated['quantity'] ?? 1),
            reason: $validated['reason'],
            actor: $request->user(),
            operationKey: isset($validated['operation_key']) ? $this->stockOperationKey($repairTicket, $request->user(), $validated['operation_key']) : null,
            notes: $validated['notes'] ?? null,
        );

        return back()->with('status_message', "Recorded damaged/DOA {$part->name} on {$repairTicket->ticket_number} (not billed to customer).");
    }

    private function stockOperationKey(RepairTicket $ticket, User $actor, string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "repair-stock/{$ticket->id}/{$actor->id}/{$key}")->toString();
    }

    public function addNote(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('update', $repairTicket);

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:1000'],
        ]);

        $this->repairTicketService->addNote($repairTicket, $validated['note'], $request->user());

        return back()->with('status_message', 'Note added to timeline.');
    }

    public function uploadPhoto(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('update', $repairTicket);

        $validated = $request->validate([
            'stage' => ['required', 'string', 'in:before_front,before_back,during,after'],
            'photo' => ['required', 'image', 'max:5120'],
        ]);

        $this->repairTicketService->uploadPhoto(
            ticket: $repairTicket,
            stage: $validated['stage'],
            file: $request->file('photo'),
            actor: $request->user(),
        );

        return back()->with('status_message', 'Repair photo uploaded.');
    }

    public function destroyPhoto(Request $request, RepairTicket $repairTicket, RepairTicketPhoto $photo): RedirectResponse
    {
        Gate::authorize('update', $repairTicket);

        if ($photo->repair_ticket_id !== $repairTicket->id) {
            abort(404);
        }

        $this->repairTicketService->deletePhoto($repairTicket, $photo, $request->user());

        return back()->with('status_message', 'Repair photo deleted.');
    }

    public function viewPhoto(Request $request, RepairTicketPhoto $photo, CustomerPortalService $portal): Response|BinaryFileResponse|StreamedResponse
    {
        $ticket = $photo->repairTicket()->with(['customer', 'repairOrder'])->firstOrFail();
        abort_unless(
            $request->user()?->can('view', $ticket)
                || $portal->hasAccess($request, $ticket),
            403,
        );

        $rawPath = (string) $photo->file_path;
        if (str_starts_with($rawPath, 'repair-photos/') && Storage::disk('local')->exists($rawPath)) {
            return Storage::disk('local')->response($rawPath, basename($rawPath), [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $rel = ltrim(str_replace('/storage/', '', $rawPath), '/');
        $filename = basename($rawPath);

        $candidates = [
            storage_path('app/public/'.$rel),
            public_path('storage/'.$rel),
            public_path('repair-photos/'.$filename),
            storage_path('app/public/repair-photos/'.$filename),
            public_path($rel),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $mime = mime_content_type($candidate) ?: 'image/jpeg';

                return response()->file($candidate, [
                    'Content-Type' => $mime,
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        $label = htmlspecialchars($photo->caption ?: ucfirst(str_replace('_', ' ', $photo->stage)));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="400" viewBox="0 0 600 400">'
            .'<rect width="600" height="400" fill="#F4F2ED"/>'
            .'<rect x="230" y="60" width="140" height="240" rx="16" fill="#FFFFFF" stroke="#111111" stroke-width="4"/>'
            .'<circle cx="300" cy="275" r="7" fill="#111111"/>'
            .'<rect x="270" y="75" width="60" height="6" rx="3" fill="#D8DDD6"/>'
            .'<circle cx="300" cy="160" r="32" fill="#FAF5EB" stroke="#F5A623" stroke-width="3"/>'
            .'<path d="M290 160 L310 160 M300 150 L300 170" stroke="#F5A623" stroke-width="3" stroke-linecap="round"/>'
            .'<text x="300" y="335" font-family="system-ui,-apple-system,sans-serif" font-size="15" font-weight="600" fill="#111111" text-anchor="middle">'.$label.'</text>'
            .'<text x="300" y="360" font-family="system-ui,-apple-system,sans-serif" font-size="12" fill="#718096" text-anchor="middle">Device photo on record</text>'
            .'</svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    public function sendReply(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('update', $repairTicket);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $this->repairTicketService->sendStaffReply($repairTicket, $validated['body'], $request->user());

        return back()->with('status_message', 'Reply sent to customer.');
    }

    public function resendEmail(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('update', $repairTicket);

        $customerEmail = $repairTicket->customer?->email;
        $recipient = trim((string) $request->input('email', $customerEmail ?? ''));

        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error_message', 'Customer does not have a valid email on file.');
        }

        $result = $this->emailService->resendRepairStatus($repairTicket, $recipient, $request->user());

        if ($result['success']) {
            return back()->with('status_message', $result['message']);
        }

        return back()->with('error_message', $result['message']);
    }
}
