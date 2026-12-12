<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Models\Part;
use App\Models\RepairTicket;
use App\Models\RepairTicketLog;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\ShopSetting;
use App\Models\StockMovement;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BackupService;
use App\Services\EmailService;
use App\Services\ReportAnalyticsService;
use App\Support\BusinessHours;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AdminController extends Controller
{
    private const AUDIT_TABS = ['User activity', 'Inventory changes', 'Repair history', 'Login history'];

    public function __construct(
        public AuditService $auditService,
        public BackupService $backupService,
        public ReportAnalyticsService $reportAnalyticsService,
        public EmailService $emailService,
    ) {}

    public function notifications(Request $request): View
    {
        $user = $request->user();

        $tabs = match (true) {
            $user->isCashier() => ['All', 'Ready-for-pickup alerts'],
            $user->isInventoryStaff() => ['All', 'Low inventory alerts'],
            $user->isTechnician() => array_values(array_filter([
                'All',
                'Repair status updates',
                'Ready-for-pickup alerts',
                $user->hasModuleAccess('Parts inventory') ? 'Low inventory alerts' : null,
            ])),
            default => [
                'All',
                'Repair status updates',
                'Ready-for-pickup alerts',
                'Low inventory alerts',
            ],
        };

        $tab = (string) $request->query('tab', 'All');
        if (! in_array($tab, $tabs, true)) {
            $tab = 'All';
        }

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $allNotifications = SystemNotification::query()
            ->with(['repairTicket.invoice', 'readByUsers'])
            ->visibleTo($user)
            ->latest('id')
            ->get();

        $pickupCount = $allNotifications->where('type', 'Ready-for-pickup alert')->count();
        $lowStockAlertsCount = $allNotifications->where('type', 'Low inventory alert')->count();

        $filtered = match ($tab) {
            'Repair status updates' => $allNotifications->where('type', 'Repair status update')->values(),
            'Ready-for-pickup alerts' => $allNotifications->where('type', 'Ready-for-pickup alert')->values(),
            'Low inventory alerts' => $allNotifications->where('type', 'Low inventory alert')->values(),
            default => $allNotifications,
        };

        $poolTotal = $filtered->count();

        if ($searchLower !== '') {
            $filtered = $filtered->filter(
                static fn (SystemNotification $n): bool => str_contains(mb_strtolower($n->type.' '.$n->channel.' '.$n->message), $searchLower)
            )->values();
        }

        return view('staff.notifications', [
            'tab' => $tab,
            'tabs' => $tabs,
            'notifications' => $filtered,
            'poolTotal' => $poolTotal,
            'sentCount' => $allNotifications->count(),
            'pickupCount' => $pickupCount,
            'lowStockAlertsCount' => $lowStockAlertsCount,
            'search' => $search,
        ]);
    }

    public function markAllNotificationsRead(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (Schema::hasTable('notification_reads')) {
            $unreadIds = SystemNotification::query()
                ->visibleTo($user)
                ->unreadFor($user)
                ->pluck('id');

            if ($unreadIds->isNotEmpty()) {
                $now = now();
                $rows = $unreadIds->map(static fn (int $id): array => [
                    'system_notification_id' => $id,
                    'user_id' => $user->id,
                    'read_at' => $now,
                ])->all();

                DB::table('notification_reads')->insertOrIgnore($rows);
            }
        } else {
            SystemNotification::query()
                ->visibleTo($user)
                ->where('is_read', false)
                ->update(['is_read' => true]);
        }

        return redirect()
            ->back(fallback: route('notifications.index'))
            ->with('status_message', 'All notifications marked as read.');
    }

    public function users(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $allUsers = User::query()->withCount('assignedRepairs')->orderBy('id')->get();
        $techsCount = $allUsers->where('role', 'Technician')->count();

        $filteredUsers = $searchLower === ''
            ? $allUsers
            : $allUsers->filter(
                static fn (User $u): bool => str_contains(mb_strtolower($u->name.' '.$u->email.' '.$u->role), $searchLower)
            )->values();

        $matrix = [];
        foreach (array_keys(RolePermission::DEFAULT_MATRIX) as $module) {
            $row = [];
            foreach (User::ROLES as $role) {
                $row[$role] = RolePermission::isAllowed($module, $role);
            }
            $matrix[$module] = $row;
        }

        $requestedAddRole = trim((string) $request->query('add', ''));
        $openAddRole = in_array($requestedAddRole, User::ROLES, true) ? $requestedAddRole : null;

        return view('staff.users', [
            'users' => $filteredUsers,
            'totalUsers' => $allUsers->count(),
            'rolesList' => User::ROLES,
            'techsCount' => $techsCount,
            'matrix' => $matrix,
            'search' => $search,
            'openAddRole' => $openAddRole,
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'role' => ['required', 'string', 'in:'.implode(',', User::ROLES)],
            'password' => ['required', 'string', Password::defaults()],
            'contact_number' => ['nullable', 'string', 'max:100'],
            'specialty' => ['nullable', 'string', 'max:255'],
        ]);

        $email = $validated['email'] ?? (Str::slug($validated['name'], '.').'.'.random_int(10, 99).'@irepair.com');

        $newUser = User::query()->create([
            'name' => trim($validated['name']),
            'email' => $email,
            'role' => $validated['role'],
            'contact_number' => ! empty($validated['contact_number']) ? trim($validated['contact_number']) : null,
            'specialty' => ! empty($validated['specialty']) ? trim($validated['specialty']) : null,
            'password' => Hash::make($validated['password']),
            'is_active' => true,
        ]);

        $this->auditService->log('user', "User {$newUser->name} was added as {$newUser->role}.", user: $request->user());

        return redirect()
            ->route('users.index')
            ->with('status_message', "User {$newUser->name} ({$newUser->email}) added.");
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'role' => ['required', 'string', 'in:'.implode(',', User::ROLES)],
            'contact_number' => ['nullable', 'string', 'max:100'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', Password::defaults()],
        ]);

        if ($user->role === 'Administrator' && $validated['role'] !== 'Administrator') {
            $otherAdmins = User::query()
                ->where('role', 'Administrator')
                ->where('id', '!=', $user->id)
                ->where('is_active', true)
                ->count();
            if ($otherAdmins === 0) {
                return redirect()
                    ->route('users.index')
                    ->with('error_message', 'Cannot change role: at least one active Administrator must remain.');
            }
        }

        if ($user->id === $request->user()->id && ! $request->boolean('is_active')) {
            return redirect()
                ->route('users.index')
                ->with('error_message', 'You cannot disable your own active account.');
        }

        $user->name = trim($validated['name']);
        $user->email = trim($validated['email']);
        $user->role = $validated['role'];
        $user->contact_number = ! empty($validated['contact_number']) ? trim($validated['contact_number']) : null;
        $user->specialty = ! empty($validated['specialty']) ? trim($validated['specialty']) : null;
        $user->is_active = $request->boolean('is_active');

        if ($request->filled('password')) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        if ($request->filled('password') || ! $user->is_active) {
            $user->signOutEverywhere();
        }

        $this->auditService->log(
            'user',
            "User {$user->name} ({$user->email}) was updated by {$request->user()->name}.",
            user: $request->user()
        );

        return redirect()
            ->route('users.index')
            ->with('status_message', "User {$user->name} was updated successfully.");
    }

    public function destroyUser(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        if ($user->id === $request->user()->id) {
            return redirect()
                ->route('users.index')
                ->with('error_message', 'You cannot delete your own account.');
        }

        if ($user->role === 'Administrator') {
            $otherAdmins = User::query()
                ->where('role', 'Administrator')
                ->where('id', '!=', $user->id)
                ->count();
            if ($otherAdmins === 0) {
                return redirect()
                    ->route('users.index')
                    ->with('error_message', 'Cannot delete the sole Administrator account.');
            }
        }

        $openAssignedCount = $user->assignedRepairs()
            ->whereNotIn('status', [
                RepairTicket::STATUS_RELEASED,
                RepairTicket::STATUS_ESTIMATE_DECLINED,
                RepairTicket::STATUS_CANCELLED,
                RepairTicket::STATUS_UNREPAIRABLE,
                'Completed',
                'Declined / Closed',
            ])
            ->count();

        if ($openAssignedCount > 0) {
            return redirect()
                ->route('users.index')
                ->with('error_message', "Cannot delete {$user->name}: {$openAssignedCount} active repair ".Str::plural('job', $openAssignedCount).' are still assigned. Reassign them first.');
        }

        $userName = $user->name;
        $userEmail = $user->email;

        $user->update(['is_active' => false]);
        $user->delete();

        $this->auditService->log(
            'user',
            "User {$userName} ({$userEmail}) was archived by {$request->user()->name}.",
            user: $request->user()
        );

        return redirect()
            ->route('users.index')
            ->with('status_message', "User {$userName} has been archived.");
    }

    public function togglePermission(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'module' => ['required', 'string', 'in:'.implode(',', array_keys(RolePermission::DEFAULT_MATRIX))],
            'role' => ['required', 'string', 'in:'.implode(',', User::ROLES)],
        ]);

        if (RolePermission::isLocked($validated['module'], $validated['role'])) {
            $reason = match (true) {
                $validated['role'] === 'Administrator' => 'Administrator always retains full access to all modules.',
                in_array($validated['module'], RolePermission::ADMINISTRATOR_ONLY_MODULES, true) => "{$validated['module']} is limited to Administrators.",
                default => 'Dashboard is always enabled as the staff workspace home.',
            };

            return redirect()
                ->route('users.index')
                ->with('error_message', $reason);
        }

        $current = RolePermission::isAllowed($validated['module'], $validated['role']);
        RolePermission::query()->updateOrCreate(
            ['module' => $validated['module'], 'role' => $validated['role']],
            ['is_allowed' => ! $current]
        );
        RolePermission::clearCache();

        $stateText = ! $current ? 'enabled' : 'disabled';
        $this->auditService->log(
            'user',
            "Access to '{$validated['module']}' {$stateText} for {$validated['role']}.",
            user: $request->user()
        );

        return redirect()
            ->route('users.index')
            ->with('status_message', "Access to '{$validated['module']}' {$stateText} for {$validated['role']}.");
    }

    public function audit(Request $request): View
    {
        abort_unless($request->user()->hasModuleAccess('Audit trail'), 403);

        [$tab, $search] = $this->auditFilters($request);
        $log = $this->auditLog($tab, $search);

        $paginator = $log['query']->paginate(30)->withQueryString();
        $rows = $paginator->getCollection()->map($log['format'])->all();

        return view('staff.audit', [
            'tab' => $tab,
            'tabs' => self::AUDIT_TABS,
            'heads' => $log['heads'],
            'rows' => $rows,
            'paginator' => $paginator,
            'totalRows' => $paginator->total(),
            'tiles' => $log['tiles'](),
            'search' => $search,
        ]);
    }

    public function exportAudit(Request $request): StreamedResponse
    {
        abort_unless($request->user()->hasModuleAccess('Audit trail'), 403);

        [$tab, $search] = $this->auditFilters($request);
        $log = $this->auditLog($tab, $search);
        $rows = $log['query']->reorder()->lazyByIdDesc(500)->map($log['format'])->all();

        $this->auditService->log(
            category: 'system',
            actionText: "Exported {$tab} audit log CSV (".count($rows).' rows'.($search !== '' ? ", filter: {$search}" : '').').',
            user: $request->user(),
        );

        $csv = $this->reportAnalyticsService->toCsv($log['heads'], $rows);

        return response()->streamDownload(static function () use ($csv): void {
            echo $csv;
        }, 'irepair-audit-'.Str::slug($tab).'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{string, string} */
    private function auditFilters(Request $request): array
    {
        $tab = (string) $request->query('tab', 'User activity');

        return [
            in_array($tab, self::AUDIT_TABS, true) ? $tab : 'User activity',
            trim((string) $request->query('q', '')),
        ];
    }

    /**
     * The newest-first query, table headings, row formatter and summary tiles for one audit trail tab.
     *
     * @return array{query: Builder, heads: list<string>, format: \Closure(AuditLog|RepairTicketLog): list<string>, tiles: \Closure(): list<array{n: int, label: string}>}
     */
    private function auditLog(string $tab, string $search): array
    {
        $like = '%'.$search.'%';

        if ($tab === 'Repair history') {
            return [
                'query' => RepairTicketLog::query()->with('repairTicket')
                    ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                        ->where('event_text', 'like', $like)
                        ->orWhere('actor_name', 'like', $like)
                        ->orWhereHas('repairTicket', fn (Builder $ticket) => $ticket->where('ticket_number', 'like', $like))))
                    ->latest('id'),
                'heads' => ['When', 'Ticket', 'Event'],
                'format' => static fn (RepairTicketLog $tl): array => [
                    $tl->created_at?->format('M j, g:i a') ?? 'Recently',
                    $tl->repairTicket?->ticket_number ?? '-',
                    $tl->event_text.' · '.$tl->actor_name,
                ],
                'tiles' => static fn (): array => [
                    ['n' => RepairTicketLog::query()->count(), 'label' => 'Events'],
                    ['n' => RepairTicket::query()->count(), 'label' => 'Tickets'],
                    ['n' => RepairTicket::query()->where('status', 'Released')->count(), 'label' => 'Released'],
                ],
            ];
        }

        $category = match ($tab) {
            'Inventory changes' => 'inventory',
            'Login history' => 'login',
            default => 'user',
        };
        $query = AuditLog::query()->where('category', $category)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('action_text', 'like', $like)
                ->when($category === 'login', fn (Builder $login) => $login
                    ->orWhere('actor_name', 'like', $like)
                    ->orWhere('ip_address', 'like', $like))))
            ->latest('id');

        return match ($category) {
            'inventory' => [
                'query' => $query,
                'heads' => ['When', 'Action'],
                'format' => static fn (AuditLog $l): array => [$l->created_at?->diffForHumans() ?? 'Recently', $l->action_text],
                'tiles' => static fn (): array => [
                    ['n' => StockMovement::query()->where('type', 'used')->count(), 'label' => 'Parts used'],
                    ['n' => StockMovement::query()->where('type', 'in')->count(), 'label' => 'Stock in'],
                    ['n' => Part::query()->whereColumn('stock_quantity', '<=', 'reorder_level')->count(), 'label' => 'Low-stock parts'],
                ],
            ],
            'login' => [
                'query' => $query,
                'heads' => ['Date and time', 'User', 'Event', 'IP address'],
                'format' => static fn (AuditLog $l): array => [
                    $l->created_at?->format('M j, Y g:i a') ?? 'Recently',
                    $l->actor_name,
                    $l->action_text,
                    $l->ip_address ?: '—',
                ],
                'tiles' => static function (): array {
                    $logins = AuditLog::query()->where('category', 'login');
                    $failedAttempts = (clone $logins)->where('action_text', 'like', 'Failed sign-in%')->count();

                    return [
                        ['n' => $logins->count() - $failedAttempts, 'label' => 'Auth events recorded'],
                        ['n' => $failedAttempts, 'label' => 'Failed attempts'],
                        ['n' => User::query()->count(), 'label' => 'Active users'],
                    ];
                },
            ],
            default => [
                'query' => $query,
                'heads' => ['When', 'Action'],
                'format' => static fn (AuditLog $l): array => [$l->created_at?->format('M j, g:i a') ?? 'Recently', $l->action_text],
                'tiles' => static fn (): array => [
                    ['n' => AuditLog::query()->where('category', 'user')->count(), 'label' => 'Entries'],
                    ['n' => AuditLog::query()->where('category', 'inventory')->count(), 'label' => 'Inventory changes'],
                    ['n' => RepairTicketLog::query()->count(), 'label' => 'Repair events'],
                ],
            ],
        };
    }

    public function backups(Request $request): View
    {
        Gate::authorize('manageBackups', User::class);

        $backups = DatabaseBackup::query()->latest('id')->get();
        $confirmId = $request->query('confirm_restore');
        $confirmBackup = $confirmId ? DatabaseBackup::query()->find($confirmId) : null;

        $settings = ShopSetting::allKeyed();

        return view('staff.backup', [
            'backups' => $backups,
            'confirmBackup' => $confirmBackup,
            'autoEnabled' => (bool) ($settings['backup_auto_enabled'] ?? true),
            'autoTime' => (string) ($settings['backup_auto_time'] ?? '02:00'),
            'autoChannel' => (string) ($settings['backup_auto_channel'] ?? 'email'),
            'autoEmail' => (string) ($settings['backup_auto_email'] ?? ''),
            'retentionDays' => (int) ($settings['backup_retention_days'] ?? 30),
            'lastRunAt' => (string) ($settings['backup_last_run_at'] ?? ''),
            'lastStatus' => (string) ($settings['backup_last_status'] ?? 'Never run'),
            'lastChannel' => (string) ($settings['backup_last_channel'] ?? ''),
            'lastError' => (string) ($settings['backup_last_error'] ?? ''),
            's3Configured' => $this->backupService->isS3Configured(),
        ]);
    }

    public function createBackup(Request $request): RedirectResponse
    {
        Gate::authorize('manageBackups', User::class);

        $validated = $request->validate([
            'destination' => ['required', 'string', 'in:Local,Email,S3,Both,Cloud,Local and cloud'],
        ]);

        $dest = $validated['destination'];

        if (in_array($dest, ['Email', 'S3', 'Both', 'Cloud', 'Local and cloud'], true)) {
            $channel = match ($dest) {
                'S3' => 's3',
                'Both', 'Local and cloud' => 'both',
                default => 'email',
            };

            $result = $this->backupService->runOffsiteBackup(
                channel: $channel,
                recipientEmail: null,
                actor: $request->user(),
                triggerSource: 'Manual Snapshot',
            );

            if ($result['success']) {
                return redirect()
                    ->route('backups.index')
                    ->with('status_message', $result['message']);
            }

            return redirect()
                ->route('backups.index')
                ->with('error_message', $result['message']);
        }

        try {
            $backup = $this->backupService->createBackup('Local', $request->user());
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('backups.index')
                ->with('error_message', 'The backup could not be created, so no backup was saved. '.$e->getMessage());
        }

        return redirect()
            ->route('backups.index')
            ->with('status_message', "Backup snapshot '{$backup->name}' created and saved to local storage.");
    }

    public function runOffsiteBackupNow(Request $request): RedirectResponse
    {
        Gate::authorize('manageBackups', User::class);

        $validated = $request->validate([
            'channel' => ['nullable', 'in:email,s3,both'],
            'recipient_email' => ['nullable', 'email'],
        ]);

        $result = $this->backupService->runOffsiteBackup(
            channel: $validated['channel'] ?? null,
            recipientEmail: $validated['recipient_email'] ?? null,
            actor: $request->user(),
            triggerSource: 'Manual Ad-hoc',
        );

        if ($result['success']) {
            return redirect()
                ->route('backups.index')
                ->with('status_message', $result['message']);
        }

        return redirect()
            ->route('backups.index')
            ->with('error_message', $result['message']);
    }

    public function updateBackupSettings(Request $request): RedirectResponse
    {
        Gate::authorize('manageBackups', User::class);

        $validated = $request->validate([
            'backup_auto_enabled' => ['nullable', 'boolean'],
            'backup_auto_time' => ['required', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'backup_auto_channel' => ['required', 'in:email,s3,both'],
            'backup_auto_email' => ['required', 'email', 'max:255'],
            'backup_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        ShopSetting::setValue('backup_auto_enabled', $request->boolean('backup_auto_enabled') ? '1' : '0');
        ShopSetting::setValue('backup_auto_time', $validated['backup_auto_time']);
        ShopSetting::setValue('backup_auto_channel', $validated['backup_auto_channel']);
        ShopSetting::setValue('backup_auto_email', trim($validated['backup_auto_email']));
        ShopSetting::setValue('backup_retention_days', (string) $validated['backup_retention_days']);

        $this->auditService->log(
            'user',
            "{$request->user()->name} updated automated off-site backup settings.",
            user: $request->user()
        );

        return redirect()
            ->route('backups.index')
            ->with('status_message', 'Automated off-site backup configuration updated successfully.');
    }

    public function downloadBackup(Request $request, DatabaseBackup $backup): BinaryFileResponse
    {
        Gate::authorize('manageBackups', User::class);

        $filePath = $this->backupService->getBackupFilePath($backup);
        abort_unless($filePath && file_exists($filePath), 404, 'Backup file not found on disk.');

        $this->auditService->log(
            category: 'user',
            actionText: "{$request->user()->name} downloaded database backup '{$backup->filename}'.",
            user: $request->user(),
        );

        return response()->download($filePath, $backup->filename);
    }

    public function restoreBackup(Request $request, DatabaseBackup $backup): RedirectResponse
    {
        Gate::authorize('manageBackups', User::class);

        $safetyBackup = $this->backupService->restoreBackup($backup, $request->user());

        return redirect()
            ->route('backups.index')
            ->with('status_message', "Database restored from {$backup->name}. The data from before the restore was saved as \"{$safetyBackup->name}\".");
    }

    public function settings(Request $request): View
    {
        abort_unless($request->user()->hasModuleAccess('Settings'), 403);

        return view('staff.settings', [
            'settings' => ShopSetting::allKeyed(),
            'shopAddresses' => ShopSetting::shopAddressesList(),
            'businessHoursSchedule' => ShopSetting::businessHoursSchedule(),
            'businessHoursDays' => BusinessHours::DAYS,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Settings'), 403);

        $validated = $request->validate([
            'shop_name' => ['required', 'string', 'max:255'],
            'shop_tagline' => ['nullable', 'string', 'max:255'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'shop_address' => ['nullable', 'string', 'max:500'],
            'shop_addresses' => ['nullable', 'array'],
            'shop_addresses.*' => ['nullable', 'string', 'max:500'],
            'shop_landmark' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:100'],
            'shop_phone_1' => ['nullable', 'string', 'max:50'],
            'shop_phone_2' => ['nullable', 'string', 'max:50'],
            'shop_email' => ['nullable', 'email', 'max:255'],
            'business_hours' => ['nullable', 'string', 'max:255'],
            'business_hours_schedule' => [
                'nullable',
                'array',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_array($value)) {
                        return;
                    }
                    foreach (BusinessHours::DAYS as $dayKey => $dayMeta) {
                        $entry = $value[$dayKey] ?? null;
                        if (! is_array($entry)) {
                            continue;
                        }
                        $closed = filter_var($entry['closed'] ?? false, FILTER_VALIDATE_BOOLEAN);
                        if ($closed) {
                            continue;
                        }
                        $openRaw = trim((string) ($entry['open'] ?? ''));
                        $closeRaw = trim((string) ($entry['close'] ?? ''));
                        if ($openRaw === '' && $closeRaw === '') {
                            continue;
                        }
                        $openMin = BusinessHours::toMinutes($openRaw);
                        $closeMin = BusinessHours::toMinutes($closeRaw);
                        if ($openMin === null || $closeMin === null) {
                            $fail("{$dayMeta['full']}: enter both valid opening and closing times (or mark as Closed).");

                            return;
                        }
                        if ($closeMin <= $openMin) {
                            $fail("{$dayMeta['full']}: closing time must be later than opening time.");

                            return;
                        }
                    }
                },
            ],
            'warranty_text' => ['nullable', 'string', 'max:150'],
            'payment_methods_text' => ['nullable', 'string', 'max:255'],
            'maps_embed_url' => [
                'nullable',
                'string',
                'max:1000',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    $trimmed = trim((string) $value);
                    if ($trimmed !== '' && ! ShopSetting::isSafeMapsEmbedUrl($trimmed)) {
                        $fail('The Google Maps embed URL must be a valid https://maps.google.com or https://www.google.com link.');
                    }
                },
            ],
            'maps_directions_url' => ['nullable', 'url:http,https', 'max:500'],
            'facebook_page_url' => ['nullable', 'url:http,https', 'max:500'],
            'messenger_url' => [
                'nullable',
                'string',
                'max:500',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    $trimmed = trim((string) $value);
                    if ($trimmed !== '' && ! ShopSetting::isValidMessengerUrl($trimmed)) {
                        $fail('The Messenger link must be a valid URL starting with https://m.me/.');
                    }
                },
            ],
            'notify_in_system' => ['nullable', 'boolean'],
            'notification_channel' => ['required', 'in:Email,None'],
            'warranty_days' => ['required', 'integer', 'min:1', 'max:730'],
            'default_reorder_level' => ['required', 'integer', 'min:0', 'max:999'],
            'default_part_markup_percent' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'mail_mailer' => ['required', 'in:smtp,log,sendmail'],
            'mail_from_address' => ['required', 'email', 'max:255'],
            'mail_from_name' => ['required', 'string', 'max:255'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
        ]);

        ShopSetting::setValue('shop_name', trim($validated['shop_name']));
        ShopSetting::setValue('branch_name', trim((string) ($validated['branch_name'] ?? '')));
        if (array_key_exists('shop_addresses', $validated) && is_array($validated['shop_addresses'])) {
            $cleanedAddresses = array_values(array_filter(array_map(
                static fn (?string $addr): string => trim((string) $addr),
                $validated['shop_addresses']
            )));
            if ($cleanedAddresses !== []) {
                ShopSetting::setValue('shop_addresses', json_encode($cleanedAddresses) ?: '[]');
                ShopSetting::setValue('shop_address', $cleanedAddresses[0]);
            }
        } elseif (array_key_exists('shop_address', $validated)) {
            $trimmedAddress = trim((string) ($validated['shop_address'] ?? ''));
            ShopSetting::setValue('shop_address', $trimmedAddress);
            if ($trimmedAddress !== '') {
                $existingAddresses = ShopSetting::shopAddressesList();
                $existingAddresses[0] = $trimmedAddress;
                ShopSetting::setValue('shop_addresses', json_encode(array_values($existingAddresses)) ?: '[]');
            }
        }
        ShopSetting::setValue('contact_number', trim((string) ($validated['contact_number'] ?? '')));

        foreach ([
            'shop_tagline',
            'shop_landmark',
            'shop_phone_1',
            'shop_phone_2',
            'shop_email',
            'warranty_text',
            'payment_methods_text',
            'maps_embed_url',
            'maps_directions_url',
            'facebook_page_url',
            'messenger_url',
        ] as $shopInfoKey) {
            if (array_key_exists($shopInfoKey, $validated)) {
                ShopSetting::setValue($shopInfoKey, trim((string) ($validated[$shopInfoKey] ?? '')));
            }
        }

        if ($request->has('business_hours_schedule')) {
            $normalizedHours = BusinessHours::normalize($validated['business_hours_schedule'] ?? []);
            if (BusinessHours::hasHours($normalizedHours)) {
                ShopSetting::setValue('business_hours_schedule', json_encode($normalizedHours) ?: '');
                ShopSetting::setValue('business_hours', BusinessHours::formatSummary($normalizedHours));
            } else {
                ShopSetting::setValue('business_hours_schedule', '');
                ShopSetting::setValue('business_hours', '');
            }
        } elseif (array_key_exists('business_hours', $validated)) {
            ShopSetting::setValue('business_hours', trim((string) ($validated['business_hours'] ?? '')));
        }
        ShopSetting::setValue('notify_in_system', $request->boolean('notify_in_system') ? '1' : '0');
        ShopSetting::setValue('notification_channel', $validated['notification_channel']);
        ShopSetting::setValue('warranty_days', (string) $validated['warranty_days']);
        ShopSetting::setValue('default_reorder_level', (string) $validated['default_reorder_level']);
        if (array_key_exists('default_part_markup_percent', $validated) && $validated['default_part_markup_percent'] !== null && $validated['default_part_markup_percent'] !== '') {
            ShopSetting::setValue('default_part_markup_percent', (string) $validated['default_part_markup_percent']);
        }

        ShopSetting::setValue('mail_mailer', $validated['mail_mailer']);
        ShopSetting::setValue('mail_from_address', trim($validated['mail_from_address']));
        ShopSetting::setValue('mail_from_name', trim($validated['mail_from_name']));
        ShopSetting::setValue('mail_host', ShopSetting::normalizeSmtpHost($validated['mail_host'] ?? ''));
        ShopSetting::setValue('mail_port', (string) ($validated['mail_port'] ?? '587'));
        ShopSetting::setValue('mail_encryption', (string) ($validated['mail_encryption'] ?? 'tls'));
        ShopSetting::setValue('mail_username', trim((string) ($validated['mail_username'] ?? '')));

        if ($request->filled('mail_password')) {
            ShopSetting::setValue('mail_password', Crypt::encryptString((string) $validated['mail_password']));
        }

        $this->emailService->configureMailer();

        $this->auditService->log('user', "{$request->user()->name} updated shop settings and email delivery configuration.", user: $request->user());

        return redirect()
            ->route('settings.index')
            ->with('status_message', 'Settings and email configuration saved.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Settings'), 403);

        $validated = $request->validate([
            'mail_mailer' => ['nullable', 'in:smtp,log,sendmail'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
        ]);

        if ($request->filled('mail_mailer')) {
            ShopSetting::setValue('mail_mailer', (string) $validated['mail_mailer']);
        }
        if ($request->filled('mail_from_address')) {
            ShopSetting::setValue('mail_from_address', trim((string) $validated['mail_from_address']));
        }
        if ($request->filled('mail_from_name')) {
            ShopSetting::setValue('mail_from_name', trim((string) $validated['mail_from_name']));
        }
        if ($request->filled('mail_host')) {
            ShopSetting::setValue('mail_host', ShopSetting::normalizeSmtpHost($validated['mail_host']));
        }
        if ($request->filled('mail_port')) {
            ShopSetting::setValue('mail_port', (string) $validated['mail_port']);
        }
        if ($request->filled('mail_encryption')) {
            ShopSetting::setValue('mail_encryption', (string) $validated['mail_encryption']);
        }
        if ($request->has('mail_username') && $validated['mail_username'] !== null) {
            ShopSetting::setValue('mail_username', trim((string) $validated['mail_username']));
        }
        if ($request->filled('mail_password')) {
            ShopSetting::setValue('mail_password', Crypt::encryptString((string) $validated['mail_password']));
        }

        $actor = $request->user();
        $result = $this->emailService->sendTestEmail($actor->email, $actor);

        if ($result['success']) {
            return redirect()
                ->route('settings.index')
                ->with('status_message', $result['message']);
        }

        return redirect()
            ->route('settings.index')
            ->with('error_message', $result['message']);
    }

    public function services(Request $request): View
    {
        abort_unless($request->user()->hasModuleAccess('Services'), 403);

        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));

        $allServices = Service::query()->ordered()->get();
        $filtered = $allServices;

        if ($category !== '' && in_array($category, Service::CATEGORIES, true)) {
            $filtered = $filtered->where('category', $category)->values();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $filtered = $filtered->filter(static function (Service $s) use ($needle): bool {
                return str_contains(mb_strtolower($s->name.' '.$s->category.' '.($s->description ?? '')), $needle);
            })->values();
        }

        return view('staff.services', [
            'services' => $filtered,
            'totalCount' => $allServices->count(),
            'activeCount' => $allServices->where('is_active', true)->count(),
            'popularCount' => $allServices->where('is_popular', true)->count(),
            'categories' => Service::CATEGORIES,
            'categoryFilter' => $category,
            'search' => $search,
        ]);
    }

    public function storeService(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Services'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(Service::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:500'],
            'estimated_price' => ['nullable', 'numeric', 'min:0'],
            'price_max' => [
                'nullable',
                'numeric',
                'min:0',
                static function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    $min = $request->input('estimated_price');
                    if ($value !== null && $value !== '' && $min !== null && $min !== '' && is_numeric($min) && is_numeric($value) && (float) $value < (float) $min) {
                        $fail('Maximum price must be greater than or equal to the starting price.');
                    }
                },
            ],
            'turnaround_text' => ['nullable', 'string', 'max:50'],
            'is_popular' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $maxOrder = (int) (Service::query()->where('category', $validated['category'])->max('sort_order') ?? 0);

        $service = Service::query()->create([
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'estimated_price' => ($validated['estimated_price'] ?? null) !== null && ($validated['estimated_price'] ?? '') !== ''
                ? (float) $validated['estimated_price']
                : null,
            'price_max' => ($validated['price_max'] ?? null) !== null && ($validated['price_max'] ?? '') !== ''
                ? (float) $validated['price_max']
                : null,
            'turnaround_text' => trim((string) ($validated['turnaround_text'] ?? '')) ?: null,
            'is_popular' => $request->boolean('is_popular'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'sort_order' => $maxOrder + 1,
        ]);

        $this->auditService->log('user', "{$request->user()->name} added service '{$service->name}' ({$service->category}).", user: $request->user());

        return redirect()
            ->route('services.index')
            ->with('status_message', "Service '{$service->name}' added to the catalog.");
    }

    public function updateService(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Services'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(Service::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:500'],
            'estimated_price' => ['nullable', 'numeric', 'min:0'],
            'price_max' => [
                'nullable',
                'numeric',
                'min:0',
                static function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    $min = $request->input('estimated_price');
                    if ($value !== null && $value !== '' && $min !== null && $min !== '' && is_numeric($min) && is_numeric($value) && (float) $value < (float) $min) {
                        $fail('Maximum price must be greater than or equal to the starting price.');
                    }
                },
            ],
            'turnaround_text' => ['nullable', 'string', 'max:50'],
            'is_popular' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $service->update([
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'estimated_price' => ($validated['estimated_price'] ?? null) !== null && ($validated['estimated_price'] ?? '') !== ''
                ? (float) $validated['estimated_price']
                : null,
            'price_max' => ($validated['price_max'] ?? null) !== null && ($validated['price_max'] ?? '') !== ''
                ? (float) $validated['price_max']
                : null,
            'turnaround_text' => trim((string) ($validated['turnaround_text'] ?? '')) ?: null,
            'is_popular' => $request->boolean('is_popular'),
            'is_active' => $request->boolean('is_active'),
        ]);

        $this->auditService->log('user', "{$request->user()->name} updated service '{$service->name}'.", user: $request->user());

        return redirect()
            ->route('services.index')
            ->with('status_message', "Service '{$service->name}' updated.");
    }

    public function destroyService(Request $request, Service $service): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Services'), 403);

        $name = $service->name;
        $service->delete();

        $this->auditService->log('user', "{$request->user()->name} removed service '{$name}'.", user: $request->user());

        return redirect()
            ->route('services.index')
            ->with('status_message', "Service '{$name}' deleted.");
    }
}
