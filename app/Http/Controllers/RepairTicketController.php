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
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CustomerPortalService;
use App\Services\EmailService;
use App\Services\InquiryService;
use App\Services\PhilippineAddressService;
use App\Services\QrCodeService;
use App\Services\RepairOrderService;
use App\Services\RepairTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
                $query->intakeQueueFor($user);
            } elseif ($scope === 'claimable') {
                $query->whereNull('technician_id')
                    ->where('status', RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT)
                    ->where('quotation_status', 'Approved')
                    ->whereDoesntHave('latestQuotation', fn ($quotation) => $quotation->where('approval_status', 'Pending'));
            } elseif ($scope === 'assigned') {
                $query->where('technician_id', $user->id)
                    ->whereNotIn('status', [RepairTicket::STATUS_RELEASED, ...RepairTicket::RETURN_STATUSES]);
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

        $today = today();
        $tomorrow = $today->copy()->addDay();
        $closedStatuses = [RepairTicket::STATUS_RELEASED, ...RepairTicket::RETURN_STATUSES];
        $diagnosisStatuses = RepairTicket::storedStatusesFor(...RepairTicket::INTAKE_STATUSES);
        $ongoingStatuses = RepairTicket::storedStatusesFor(...RepairTicket::WORKSHOP_STATUSES);
        $totals = (clone $query)->withoutEagerLoads()->reorder()->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')->pluck('total', 'status');
        $receivedTodayCount = (clone $query)->withoutEagerLoads()->where('created_at', '>=', $today)->where('created_at', '<', $tomorrow)->count();
        $overdueCount = (clone $query)->withoutEagerLoads()->overdue()->count();
        $receivedOrDiagCount = $totals->only($diagnosisStatuses)->sum();
        $awaitingApprovalCount = $totals->only(RepairTicket::storedStatusesFor(RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL))->sum();
        $awaitingAssignmentCount = $totals->get(RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, 0);
        $inProgressCount = $totals->only($ongoingStatuses)->sum();
        $readyCount = $totals->only(RepairTicket::storedStatusesFor(RepairTicket::STATUS_READY_FOR_PICKUP))->sum();
        $unassignedCount = (clone $query)->withoutEagerLoads()->whereNull('technician_id')->whereNotIn('status', $closedStatuses)->count();

        match ($statusFilter) {
            '' => null,
            'received_today' => $query->where('created_at', '>=', $today)->where('created_at', '<', $tomorrow),
            'overdue' => $query->overdue(),
            'active' => $query->whereNotIn('status', $closedStatuses),
            'history' => $query->whereIn('status', $closedStatuses),
            'unassigned' => $query->whereNull('technician_id')->whereNotIn('status', $closedStatuses),
            'diagnosis' => $query->whereIn('status', $diagnosisStatuses),
            'ongoing' => $query->whereIn('status', $ongoingStatuses),
            default => $query->whereIn('status', array_unique([$statusFilter, ...RepairTicket::storedStatusesFor($statusFilter)])),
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

        $filteredTechnician = is_numeric($technicianFilter)
            ? User::query()->where('role', 'Technician')->find((int) $technicianFilter)
            : null;

        return view('staff.repairs', [
            'tickets' => $query->paginate(25)->withQueryString(),
            'totalCount' => $totals->sum(),
            'receivedTodayCount' => $receivedTodayCount,
            'overdueCount' => $overdueCount,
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
            'filteredTechnician' => $filteredTechnician,
        ]);
    }

    public function devices(Request $request): View
    {
        Gate::authorize('viewAny', RepairTicket::class);

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));

        $visibleTickets = static function ($tickets) use ($user): void {
            if ($user->isTechnician()) {
                $tickets->where(static fn ($own) => $own->whereNull('technician_id')
                    ->orWhere('technician_id', $user->id)
                    ->orWhere('received_by_user_id', $user->id)
                    ->orWhere('diagnosed_by_user_id', $user->id));
            }
        };
        $previousRepairs = static fn ($histories) => $histories->where('has_previous_repair', 'yes');

        $devicesQuery = Device::query()
            ->when($user->isTechnician(), static fn ($query) => $query->whereHas('repairTickets', $visibleTickets));

        $totalDevices = (clone $devicesQuery)->count();
        $withAccessories = (clone $devicesQuery)->whereNotNull('accessories')->where('accessories', '!=', '')->count();
        $repairedMultiple = (clone $devicesQuery)->where(static fn ($query) => $query
            ->whereHas('repairTickets', $visibleTickets, '>', 1)
            ->orWhereHas('repairHistories', $previousRepairs))->count();

        $rows = $devicesQuery
            ->with(['customer', 'repairTickets' => $visibleTickets])
            ->withCount(['repairTickets as repairs_count' => $visibleTickets, 'repairHistories as previous_history_count' => $previousRepairs])
            ->when($search !== '', static fn ($query) => $query->where(static function ($match) use ($search, $visibleTickets): void {
                $like = '%'.$search.'%';
                $match->where('brand_model', 'like', $like)
                    ->orWhere('serial_imei', 'like', $like)
                    ->orWhere('accessories', 'like', $like)
                    ->orWhereHas('customer', static fn ($customer) => $customer->where('name', 'like', $like))
                    ->orWhereHas('repairTickets', static function ($ticket) use ($like, $visibleTickets): void {
                        $visibleTickets($ticket);
                        $ticket->where('ticket_number', 'like', $like);
                    });
            }))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(static fn (Device $device): array => [
                'device' => $device,
                'owner' => $device->customer?->name ?? '-',
                'serial' => $device->serial_imei ?: 'Not recorded',
                'accessories' => $device->accessories ?: 'None',
                'repairs_count' => $device->repairs_count,
                'previous_history_count' => $device->previous_history_count,
                'latest_ticket' => $device->repairTickets->sortByDesc('id')->first(),
            ]);

        return view('staff.devices', [
            'deviceRows' => $rows,
            'totalDevices' => $totalDevices,
            'repairedMultiple' => $repairedMultiple,
            'withAccessories' => $withAccessories,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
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

        $prefillInquiry = null;
        if ($request->query('inquiry_id') !== null) {
            abort_unless($request->user()->hasModuleAccess('Inquiries'), 403);
            $prefillInquiry = Inquiry::query()->findOrFail($request->integer('inquiry_id'));
            if (! $prefillInquiry->canConvertToRepair()) {
                return to_route('inquiries.convert', $prefillInquiry);
            }
        }

        $oldInput = (array) $request->session()->getOldInput();
        if ((string) ($oldInput['inquiry_id'] ?? '') !== (string) $prefillInquiry?->id) {
            $oldInput = [];
        }

        $canSelectExistingCustomer = $request->user()->can('viewAny', Customer::class);
        $match = $prefillInquiry ? $this->inquiryService->customerMatch($prefillInquiry) : null;
        $verifiedCustomer = $canSelectExistingCustomer ? $match['verified'] ?? null : null;
        $reviewCandidates = $canSelectExistingCustomer && $match && ! $verifiedCustomer
            ? $match['candidates']->loadMissing($this->intakeCustomerRelations())
            : [];
        $prefillCustomer = null;
        if ($canSelectExistingCustomer && ($oldInput['customer_mode'] ?? null) !== 'new') {
            $requestedCustomerId = $oldInput['customer_id'] ?? ($prefillInquiry ? null : $request->query('customer_id'));
            $prefillCustomer = is_numeric($requestedCustomerId)
                ? Customer::query()->with($this->intakeCustomerRelations())->find((int) $requestedCustomerId)
                : $verifiedCustomer?->loadMissing($this->intakeCustomerRelations());
        }

        $hasOldAddressInput = ! empty($oldInput['region_id'])
            || ! empty($oldInput['city_municipality_id'])
            || ! empty($oldInput['barangay_id'])
            || ! empty($oldInput['street_address'])
            || ! empty($oldInput['address']);

        $initialAddress = $hasOldAddressInput && ! ($prefillInquiry && $prefillCustomer)
            ? $this->addressService->buildInitialPayloadFromOldInput($oldInput)
            : ($prefillCustomer?->structuredAddressPayload() ?? ['formatted_address' => $prefillInquiry?->customer_address ?? '']);

        return view('staff.intake', [
            'intakeKey' => (string) Str::uuid(),
            'registeredTickets' => $registeredTickets,
            'prefillCustomer' => $prefillCustomer,
            'prefillInquiry' => $prefillInquiry,
            'prefillDeviceId' => $prefillInquiry ? null : $prefillCustomer?->devices->find($request->integer('device_id'))?->id,
            'oldIntakeInput' => $oldInput,
            'canSelectExistingCustomer' => $canSelectExistingCustomer,
            'inquiryCustomerReview' => [
                'verifiedId' => $verifiedCustomer?->id,
                'hasCandidates' => $match !== null && $match['candidates']->isNotEmpty(),
                'candidates' => $reviewCandidates,
            ],
            'initialAddress' => $initialAddress,
            'portalUrl' => route('portal.track'),
            'portalQr' => $this->qrCodeService->generateSvg(route('portal.track')),
        ]);
    }

    public function intakeCustomers(Request $request): JsonResponse
    {
        Gate::authorize('create', RepairTicket::class);
        Gate::authorize('viewAny', Customer::class);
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

    public function storeInquiryIntake(Request $request, Inquiry $inquiry): RedirectResponse
    {
        Gate::authorize('create', RepairTicket::class);
        abort_unless($request->user()->hasModuleAccess('Inquiries'), 403);

        if ($inquiry->isConverted() && $inquiry->convertedRepair) {
            return to_route('repairs.show', $inquiry->convertedRepair);
        }

        $request->merge(['inquiry_id' => $inquiry->id]);
        if (! $request->has('customer_mode')) {
            $verified = $request->user()->can('viewAny', Customer::class)
                ? $this->inquiryService->customerMatch($inquiry)['verified']
                : null;
            $request->merge(['customer_mode' => $verified ? 'existing' : 'new', 'customer_id' => $verified?->id]);
        }

        return $this->store($request);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', RepairTicket::class);

        $isExistingCustomer = $request->input('customer_mode') === 'existing';
        $useSavedContact = $request->filled('inquiry_id') && $isExistingCustomer;
        if ($request->filled('inquiry_id')) {
            abort_unless($request->user()->hasModuleAccess('Inquiries'), 403);
        }
        if ($isExistingCustomer) {
            Gate::authorize('viewAny', Customer::class);
        }

        $validated = $request->validate([
            'inquiry_id' => ['nullable', 'integer', 'exists:inquiries,id'],
            'intake_key' => ['nullable', 'uuid'],
            'customer_mode' => ['required', 'in:new,existing'],
            'customer_id' => ['required_if:customer_mode,existing', 'nullable', 'integer', 'exists:customers,id'],
            'confirmed_customer' => ['nullable', 'string', 'max:30'],
            'name' => ['required_if:customer_mode,new', 'nullable', 'string', 'max:255'],
            'mobile' => [Rule::excludeIf($useSavedContact), 'required', 'string', 'regex:/\d{4}/', 'max:40'],
            'email' => [Rule::excludeIf($useSavedContact), 'required', 'email', 'max:255'],
            'address' => [Rule::excludeIf($useSavedContact), 'required_without_all:addresses,region_id,city_municipality_id,barangay_id,municipality_city,barangay', 'nullable', 'string', 'max:500'],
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
            'customer_id.required_if' => 'Select an existing customer or switch to New customer.',
            'customer_id.exists' => 'The selected customer could not be found. Please select an existing customer again.',
            'name.required_if' => 'Enter the new customer\'s full name, or switch to Existing customer.',
            'mobile.regex' => 'Enter a mobile number with at least 4 digits.',
            'email.required' => 'Enter the customer\'s email address for repair updates and receipts.',
            'address.required_without_all' => 'Select the customer\'s region, city/municipality, and barangay.',
            'devices.*.brand_model.required' => 'Enter the brand and model for each device.',
            'devices.*.problem_description.required' => 'Describe what is wrong for each device.',
        ]);

        $resolvedPsgc = $this->addressService->validateAndResolve($useSavedContact ? [] : $validated);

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
        if (! $useSavedContact && ! $resolvedPsgc['has_structured'] && ! empty($validated['addresses'])) {
            foreach (array_values($validated['addresses']) as $aIdx => $addrRow) {
                $addressesPayload[] = [
                    'label' => $addrRow['label'] ?? 'Home',
                    'address' => $addrRow['address'],
                    'is_primary' => $aIdx === $primaryIdx || (bool) ($addrRow['is_primary'] ?? false),
                ];
            }
        }

        if (! $useSavedContact && $resolvedAddress === '' && $addressesPayload === []) {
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
        $intakeKey = $inquiryId !== null
            ? hash('sha256', 'inquiry-intake:'.$inquiryId)
            : (isset($validated['intake_key']) ? hash('sha256', $request->user()->id.':'.$validated['intake_key']) : null);

        try {
            $register = function () use ($validated, $resolvedPsgc, $resolvedAddress, $addressesPayload, $devicesPayload, $request, $inquiryId, $intakeKey, $useSavedContact, &$convertedInquiry): array {
                if ($inquiryId === null && $intakeKey !== null && ($existingOrder = RepairOrder::query()->where('intake_key', $intakeKey)->first())) {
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
                    if (! $lockedInquiry->canConvertToRepair()) {
                        throw ValidationException::withMessages([
                            'inquiry_id' => 'Reopen the closed inquiry before registering a repair.',
                        ]);
                    }
                    $match = $this->inquiryService->customerMatch($lockedInquiry);
                    $selection = $useSavedContact ? (string) $validated['customer_id'] : 'new';
                    $needsConfirmation = $useSavedContact
                        ? $selection !== (string) $match['verified']?->id
                        : $match['candidates']->isNotEmpty();
                    if ($needsConfirmation && $selection !== ($validated['confirmed_customer'] ?? null)) {
                        throw ValidationException::withMessages([
                            'customer_id' => 'Confirm the customer selection for this inquiry before registering the repair.',
                        ]);
                    }
                }

                $tickets = $this->repairTicketService->registerIntake(
                    customerData: [
                        'mode' => $validated['customer_mode'],
                        'customer_id' => $validated['customer_id'] ?? null,
                        'name' => (string) ($validated['name'] ?? ''),
                        'mobile' => (string) ($validated['mobile'] ?? ''),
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
                    preserveCustomerDetails: $useSavedContact,
                );

                if ($lockedInquiry !== null && isset($tickets[0])) {
                    $firstTicket = $tickets[0];
                    $previousStatus = $lockedInquiry->status;

                    if ($lockedInquiry->attachment_path) {
                        $this->repairTicketService->attachLocalFileAsPhoto(
                            ticket: $firstTicket,
                            localStoragePath: $lockedInquiry->attachment_path,
                            actor: $request->user(),
                            stage: RepairTicketPhoto::STAGE_INQUIRY,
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
            };
            $transaction = static fn (): array => DB::transaction($register, attempts: 3);

            $created = Customer::withContactWriteLock($transaction);
        } catch (UniqueConstraintViolationException $exception) {
            $existingOrder = $intakeKey === null ? null : RepairOrder::query()->where('intake_key', $intakeKey)->first();
            if ($existingOrder === null) {
                throw $exception;
            }

            $created = $existingOrder->jobs->all();
        }

        if ($convertedInquiry !== null && isset($created[0])) {
            $ticket = $created[0];
            $order = $ticket->repairOrder;
            if ($ticket->customer !== null && $convertedInquiry->canShareRepairTrackingWithInquiryContact($ticket->customer)) {
                $this->emailService->sendInquiryConverted(
                    $convertedInquiry,
                    $ticket,
                    $this->inquiryService->conversationUrlFor($convertedInquiry),
                );
            } elseif ($order !== null) {
                $this->emailService->sendRepairOrderUpdate(
                    $order,
                    'Devices received for repair',
                    'Use this tracking reference to follow your devices and review their estimates.',
                    array_column($order->intake_receipt['devices'] ?? [], 'device'),
                );
            }
        }

        if ($request->routeIs('inquiries.convert.store')) {
            return to_route('repairs.show', $created[0]);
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
            'approvedQuotation',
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

        return view('repairs.show', [
            'ticket' => $repairTicket,
            'order' => $order,
            'orderJobs' => $orderJobs,
            'orderSummary' => $orderSummary,
            'documentLinks' => $order ? $this->repairOrderService->documentLinks($order, $orderJobs, $request->user()) : [],
            'availableParts' => $availableParts,
            'deviceProgress' => $repairTicket->workspaceProgress(),
            'technicians' => $this->assignmentTechnicians(),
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
            ->awaitingTechnicianAssignment()
            ->latest('id')
            ->get();

        $assignedTickets = RepairTicket::query()
            ->with(['customer', 'device', 'receivedBy', 'diagnosedBy', 'technician', 'approvedQuotation', 'latestQuotation', 'activeAssignment.assignedBy'])
            ->whereNotNull('technician_id')
            ->whereNotIn('status', [RepairTicket::STATUS_RELEASED, ...RepairTicket::RETURN_STATUSES])
            ->latest('id')
            ->get();

        $assignmentHistory = RepairAssignment::query()
            ->with(['repairTicket.device', 'repairTicket.customer', 'previousTechnician', 'assignedTechnician', 'assignedBy'])
            ->latest('assigned_at')
            ->latest('id')
            ->limit(50)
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
            'technicians' => $this->assignmentTechnicians(),
        ]);
    }

    /** @return Collection<int, User> */
    private function assignmentTechnicians(): Collection
    {
        return User::query()
            ->where('role', 'Technician')
            ->where('is_active', true)
            ->withCount(['assignedRepairs as active_repairs_count' => static function ($q): void {
                $q->whereNotIn('status', [RepairTicket::STATUS_RELEASED, ...RepairTicket::RETURN_STATUSES]);
            }])
            ->orderBy('active_repairs_count')
            ->orderBy('name')
            ->get();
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

        return to_route('repairs.show', ['repairTicket' => $repairTicket, 'tab' => 'repair'])->with('status_message', 'Device assigned to you.');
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
            'identified_problem' => ['required', 'string', 'max:3000'],
            'recommended_repair' => ['required', 'string', 'max:3000'],
            'repair_type' => ['nullable', 'in:parts,labor'],
            'parts_summary' => ['nullable', 'string', 'max:1000'],
            'diagnosis_notes' => ['nullable', 'string', 'max:2000'],
            'parts_cost' => ['nullable', 'numeric', 'min:0'],
            'labor_cost' => ['required', 'numeric', 'min:0'],
            'service_fee' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
            'zero_cost_reason' => ['nullable', 'string', 'max:500'],
            'estimated_parts' => ['nullable', 'array', 'max:20'],
            'parts_confirmed' => ['sometimes', 'accepted'],
            'estimated_parts.*.part_id' => ['required', 'integer', 'exists:parts,id'],
            'estimated_parts.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'decision' => ['nullable', Rule::in(RepairQuotation::STATUSES)],
            'estimate_version' => ['required_with:decision', 'integer', 'min:1'],
            'decision_method' => ['exclude_unless:decision,Approved', 'nullable', Rule::in(RepairQuotation::STAFF_APPROVAL_METHODS)],
            'approved_total' => ['exclude_unless:decision,Approved', 'required', 'numeric', 'min:0'],
            'decision_notes' => ['exclude_unless:decision,Declined', 'nullable', 'string', 'max:1000'],
        ]);

        if (($validated['repair_type'] ?? null) === 'labor') {
            $validated['estimated_parts'] = [];
            $validated['parts_cost'] = 0;
            $validated['parts_summary'] = null;
        }

        if (($validated['repair_type'] ?? null) === 'parts'
            && empty($validated['estimated_parts'])
            && trim((string) ($validated['parts_summary'] ?? '')) === ''
            && (float) ($validated['parts_cost'] ?? 0) <= 0) {
            throw ValidationException::withMessages([
                'estimated_parts' => 'Add at least one replacement part to the estimate, or choose Labor only.',
            ]);
        }

        $quotation = $this->repairTicketService->createQuotation($repairTicket, $validated, $request->user());

        $response = isset($validated['decision'])
            ? to_route('repairs.show', ['repairTicket' => $repairTicket, 'tab' => $quotation->isApproved() ? 'repair' : 'quotation'])
            : back();

        return $response->with('status_message', $this->quotationStatusMessage($quotation, $repairTicket));
    }

    public function decideQuotation(Request $request, RepairTicket $repairTicket, RepairQuotation $quotation): RedirectResponse
    {
        Gate::authorize('recordCustomerDecision', $repairTicket);

        $validated = $request->validate([
            'decision' => ['required', 'in:Approved,Declined'],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
            'decision_method' => ['nullable', Rule::in(RepairQuotation::STAFF_APPROVAL_METHODS)],
        ]);

        $updated = $this->repairTicketService->recordQuotationDecision(
            ticket: $repairTicket,
            quotation: $quotation,
            decision: $validated['decision'],
            notes: $validated['decision_notes'] ?? null,
            actor: $request->user(),
            decisionMethod: $validated['decision_method'] ?? 'Staff Assisted',
        );

        $response = $updated->isApproved() && Gate::allows('view', $repairTicket)
            ? to_route('repairs.show', ['repairTicket' => $repairTicket, 'tab' => 'repair'])
            : back();

        return $response->with('status_message', $this->quotationStatusMessage($updated, $repairTicket));
    }

    private function quotationStatusMessage(RepairQuotation $quotation, RepairTicket $ticket): string
    {
        if ($quotation->isApproved()) {
            return $ticket->technician_id
                ? "Customer approval recorded for Estimate v{$quotation->version}. Repair may resume."
                : "Customer approval recorded for Estimate v{$quotation->version}. Queued for Manager technician assignment.";
        }

        if ($quotation->isDeclined()) {
            return "Customer decline recorded for Estimate v{$quotation->version}.";
        }

        return "Estimate v{$quotation->version} submitted (₱".number_format((float) $quotation->estimated_total, 2).'). Awaiting customer approval.';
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

        $targetStatus = RepairTicket::canonicalStatus($validated['status']);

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

        $redirect = $request->input('workspace_tab') === 'repair'
            ? to_route('repairs.show', ['repairTicket' => $repairTicket, 'tab' => 'repair'])
            : back();

        return $redirect->with('status_message', "Ticket {$repairTicket->ticket_number} moved to {$updated->status}.");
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
            'quality_checked' => ['nullable', 'boolean'],
            'notify_customer' => ['nullable', 'boolean'],
        ], [
            'status.in' => 'Invalid device repair status.',
        ]);

        $targetStatus = RepairTicket::canonicalStatus($validated['status']);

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
            qualityChecked: $request->boolean('quality_checked'),
        );

        $deviceLabel = $updatedDevice->device?->brand_model ?? 'Device';

        return back()->with('status_message', "{$deviceLabel} on {$repairTicket->ticket_number} updated to {$updatedDevice->status}.");
    }

    public function updateDetails(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('update', $repairTicket);

        $savingDiagnosis = $request->boolean('inspection_form');
        if ($savingDiagnosis || $request->hasAny(RepairTicket::DIAGNOSIS_FIELDS)) {
            Gate::authorize('diagnose', $repairTicket);
        }

        $validated = $request->validate([
            'due_label' => ['nullable', 'string', 'max:80'],
            'due_date' => ['nullable', 'date'],
            'physical_condition' => ['nullable', 'string', 'max:2000'],
            'intake_color' => ['nullable', 'string', 'max:80'],
            'intake_notes' => ['nullable', 'string', 'max:2000'],
            'powers_on' => ['nullable', 'boolean'],
            'accessories_received' => ['nullable', 'boolean'],
            'sim_sd_removed' => ['nullable', 'boolean'],
            'backup_offered' => ['nullable', 'boolean'],
            'inspection_results' => ['sometimes', 'array:'.implode(',', array_keys(RepairTicket::LEGACY_INSPECTION_DEFAULTS))],
            'inspection_results.*' => ['required', Rule::in(array_keys(RepairTicket::INSPECTION_OPTIONS))],
            'findings' => [Rule::requiredIf($savingDiagnosis), 'nullable', 'string', 'max:3000'],
            'customer_explanation' => ['nullable', 'string', 'max:3000'],
            'recommended_repair' => [Rule::requiredIf($savingDiagnosis), 'nullable', 'string', 'max:3000'],
            'technician_remarks' => ['nullable', 'string', 'max:3000'],
            'completion_summary' => ['nullable', 'string', 'max:3000'],
            'work_performed' => ['nullable', 'string', 'max:3000'],
            'completion_notes' => ['nullable', 'string', 'max:3000'],
            'labor_cost' => ['nullable', 'numeric', 'min:0'],
            'service_fee' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
        ], [], ['findings' => 'identified problem']);

        $this->repairTicketService->updateDetails($repairTicket, $validated, $request->user());

        if ($savingDiagnosis) {
            return redirect()
                ->route('repairs.show', ['repairTicket' => $repairTicket, 'tab' => 'quotation'])
                ->with('status_message', "Saved inspection and diagnosis for {$repairTicket->ticket_number}. You can now prepare the repair estimate.");
        }

        if ($request->boolean('intake_correction')) {
            return to_route('repairs.show', ['repairTicket' => $repairTicket, 'tab' => 'diagnosis'])
                ->with('status_message', 'Intake details updated.');
        }

        return back()->with('status_message', "Saved schedule for {$repairTicket->ticket_number}.");
    }

    public function attachPart(Request $request, RepairTicket $repairTicket): RedirectResponse
    {
        Gate::authorize('performRepair', $repairTicket);

        $validated = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'part_scope' => ['nullable', Rule::in(array_keys(StockMovement::REPAIR_PART_SCOPES))],
            'part_reason' => ['required_if:part_scope,substitute,additional', 'nullable', 'string', 'max:500'],
            'operation_key' => ['nullable', 'uuid'],
            'approved_estimate_id' => ['nullable', 'integer', 'min:1'],
            'compatibility_confirmed' => ['nullable', 'boolean'],
        ]);

        $part = Part::query()->findOrFail($validated['part_id']);
        $this->repairTicketService->attachPart(
            ticket: $repairTicket,
            part: $part,
            quantity: (int) ($validated['quantity'] ?? 1),
            actor: $request->user(),
            scope: $validated['part_scope'] ?? null,
            reason: $validated['part_reason'] ?? null,
            operationKey: isset($validated['operation_key']) ? $this->stockOperationKey($repairTicket, $request->user(), $validated['operation_key']) : null,
            approvedEstimateId: isset($validated['approved_estimate_id']) ? (int) $validated['approved_estimate_id'] : null,
            compatibilityConfirmed: $request->boolean('compatibility_confirmed'),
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
