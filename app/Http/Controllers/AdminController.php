<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Models\GalleryPost;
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
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminController extends Controller
{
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
            ->with('repairTicket.invoice')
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
        SystemNotification::query()
            ->visibleTo($request->user())
            ->where('is_read', false)
            ->update(['is_read' => true]);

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
            'password' => ['nullable', 'string', 'min:6'],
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
            'password' => Hash::make($validated['password'] ?? 'password'),
            'is_active' => true,
        ]);

        $this->auditService->log('user', "User {$newUser->name} was added as {$newUser->role}.", user: $request->user());

        return redirect()
            ->route('users.index')
            ->with('status_message', "User {$newUser->name} ({$newUser->email}) added. Default password: password");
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
            'password' => ['nullable', 'string', 'min:6'],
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

        $userName = $user->name;
        $userEmail = $user->email;

        $user->assignedRepairs()->update(['technician_id' => null]);
        $user->delete();

        $this->auditService->log(
            'user',
            "User {$userName} ({$userEmail}) was deleted by {$request->user()->name}.",
            user: $request->user()
        );

        return redirect()
            ->route('users.index')
            ->with('status_message', "User {$userName} has been deleted.");
    }

    public function togglePermission(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'module' => ['required', 'string', 'in:'.implode(',', array_keys(RolePermission::DEFAULT_MATRIX))],
            'role' => ['required', 'string', 'in:'.implode(',', User::ROLES)],
        ]);

        if (RolePermission::isLocked($validated['module'], $validated['role'])) {
            $reason = $validated['role'] === 'Administrator'
                ? 'Administrator always retains full access to all modules.'
                : 'Dashboard is always enabled as the staff workspace home.';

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

        $tabs = ['User activity', 'Inventory changes', 'Repair history', 'Login history'];
        $tab = (string) $request->query('tab', 'User activity');
        if (! in_array($tab, $tabs, true)) {
            $tab = 'User activity';
        }

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $heads = ['When', 'Action'];
        $rows = [];
        $tiles = [];

        if ($tab === 'Inventory changes') {
            $logs = AuditLog::query()->where('category', 'inventory')->latest('id')->get();
            $rows = $logs->map(static fn (AuditLog $l): array => [$l->created_at?->diffForHumans() ?? 'Recently', $l->action_text])->all();
            $tiles = [
                ['n' => StockMovement::query()->where('type', 'used')->count(), 'label' => 'Parts used'],
                ['n' => StockMovement::query()->where('type', 'in')->count(), 'label' => 'Stock in'],
                ['n' => Part::query()->whereColumn('stock_quantity', '<=', 'reorder_level')->count(), 'label' => 'Low-stock parts'],
            ];
        } elseif ($tab === 'Repair history') {
            $heads = ['When', 'Ticket', 'Event'];
            $tlogs = RepairTicketLog::query()->with('repairTicket')->latest('id')->get();
            $rows = $tlogs->map(static fn (RepairTicketLog $tl): array => [
                $tl->created_at?->format('M j, g:i a') ?? 'Recently',
                $tl->repairTicket?->ticket_number ?? '-',
                $tl->event_text.' · '.$tl->actor_name,
            ])->all();
            $tiles = [
                ['n' => $tlogs->count(), 'label' => 'Events'],
                ['n' => RepairTicket::query()->count(), 'label' => 'Tickets'],
                ['n' => RepairTicket::query()->where('status', 'Released')->count(), 'label' => 'Released'],
            ];
        } elseif ($tab === 'Login history') {
            $heads = ['Date and time', 'User', 'Event'];
            $llogs = AuditLog::query()->where('category', 'login')->latest('id')->get();
            $rows = $llogs->map(static fn (AuditLog $l): array => [
                $l->created_at?->format('M j, Y g:i a') ?? 'Recently',
                $l->actor_name,
                $l->action_text,
            ])->all();
            $tiles = [
                ['n' => $llogs->count(), 'label' => 'Logins recorded'],
                ['n' => 0, 'label' => 'Failed attempts'],
                ['n' => User::query()->count(), 'label' => 'Users'],
            ];
        } else {
            $ulogs = AuditLog::query()->where('category', 'user')->latest('id')->get();
            $rows = $ulogs->map(static fn (AuditLog $l): array => [
                $l->created_at?->format('M j, g:i a') ?? 'Recently',
                $l->action_text,
            ])->all();
            $tiles = [
                ['n' => $ulogs->count(), 'label' => 'Entries'],
                ['n' => AuditLog::query()->where('category', 'inventory')->count(), 'label' => 'Inventory changes'],
                ['n' => RepairTicketLog::query()->count(), 'label' => 'Repair events'],
            ];
        }

        $totalRows = count($rows);
        if ($searchLower !== '') {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $r): bool => str_contains(mb_strtolower(implode(' ', $r)), $searchLower)
            ));
        }

        $csvPreview = $this->reportAnalyticsService->toCsv($heads, $rows);

        return view('staff.audit', [
            'tab' => $tab,
            'tabs' => $tabs,
            'heads' => $heads,
            'rows' => $rows,
            'totalRows' => $totalRows,
            'tiles' => $tiles,
            'csvPreview' => $csvPreview,
            'search' => $search,
        ]);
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
            'autoEmail' => (string) ($settings['backup_auto_email'] ?? 'irepairshop2026@gmail.com'),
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

        $backup = $this->backupService->createBackup('Local', $request->user());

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

    public function downloadBackup(DatabaseBackup $backup): BinaryFileResponse
    {
        Gate::authorize('manageBackups', User::class);

        $filePath = $this->backupService->getBackupFilePath($backup);
        abort_unless($filePath && file_exists($filePath), 404, 'Backup file not found on disk.');

        return response()->download($filePath, $backup->filename);
    }

    public function restoreBackup(Request $request, DatabaseBackup $backup): RedirectResponse
    {
        Gate::authorize('manageBackups', User::class);

        $this->backupService->restoreBackup($backup, $request->user());

        return redirect()
            ->route('backups.index')
            ->with('status_message', "Database restored from {$backup->name}.");
    }

    public function settings(Request $request): View
    {
        abort_unless($request->user()->hasModuleAccess('Settings'), 403);

        return view('staff.settings', [
            'settings' => ShopSetting::allKeyed(),
            'shopAddresses' => ShopSetting::shopAddressesList(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Settings'), 403);

        $validated = $request->validate([
            'shop_name' => ['required', 'string', 'max:255'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'shop_addresses' => ['nullable', 'array'],
            'shop_addresses.*' => ['nullable', 'string', 'max:500'],
            'contact_number' => ['nullable', 'string', 'max:100'],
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
            }
        }
        ShopSetting::setValue('contact_number', trim((string) ($validated['contact_number'] ?? '')));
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
            ShopSetting::setValue('mail_password', (string) $validated['mail_password']);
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
            'test_email' => ['required', 'email'],
            'mail_mailer' => ['nullable', 'in:smtp,log,sendmail'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
        ], [
            'test_email.required' => 'Enter a recipient email address to send a test message.',
            'test_email.email' => 'Enter a valid email address.',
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
            ShopSetting::setValue('mail_password', (string) $validated['mail_password']);
        }

        $result = $this->emailService->sendTestEmail($validated['test_email'], $request->user());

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
            'is_popular' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $maxOrder = (int) (Service::query()->where('category', $validated['category'])->max('sort_order') ?? 0);

        $service = Service::query()->create([
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'estimated_price' => $validated['estimated_price'] !== null && $validated['estimated_price'] !== ''
                ? (float) $validated['estimated_price']
                : null,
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
            'is_popular' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $service->update([
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'estimated_price' => $validated['estimated_price'] !== null && $validated['estimated_price'] !== ''
                ? (float) $validated['estimated_price']
                : null,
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

    public function gallery(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Customer reviews'), 403);

        return redirect()->route('reviews.index');
    }

    public function storeGalleryPost(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Gallery'), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'tag' => ['required', 'string', 'max:60'],
            'service_name' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:1000'],
            'customer_name' => ['required', 'string', 'max:255'],
            'social_platform' => ['required', 'string', Rule::in(GalleryPost::SOCIAL_PLATFORMS)],
            'social_handle' => ['nullable', 'string', 'max:120'],
            'social_post_url' => ['nullable', 'url', 'max:500'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'customer_quote' => ['required', 'string', 'max:1000'],
            'posted_at_label' => ['nullable', 'string', 'max:60'],
        ]);

        $imagePath = trim((string) ($validated['image_path'] ?? ''));
        if ($request->hasFile('photo')) {
            $stored = $request->file('photo')->store('gallery-posts', 'public');
            $imagePath = '/storage/'.$stored;
        }

        if ($imagePath === '') {
            $imagePath = '/images/release-iphone-1.jpg';
        }

        $maxOrder = (int) (GalleryPost::query()->max('sort_order') ?? 0);

        $post = GalleryPost::query()->create([
            'title' => trim($validated['title']),
            'tag' => trim($validated['tag']),
            'service_name' => trim((string) ($validated['service_name'] ?? '')) ?: null,
            'image_path' => $imagePath,
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'customer_name' => trim($validated['customer_name']),
            'social_platform' => $validated['social_platform'],
            'social_handle' => trim((string) ($validated['social_handle'] ?? '')) ?: null,
            'social_post_url' => trim((string) ($validated['social_post_url'] ?? '')) ?: null,
            'rating' => (int) $validated['rating'],
            'customer_quote' => trim($validated['customer_quote']),
            'posted_at_label' => trim((string) ($validated['posted_at_label'] ?? '')) ?: now()->format('M j, Y'),
            'is_active' => true,
            'sort_order' => $maxOrder + 1,
        ]);

        $this->auditService->log('user', "{$request->user()->name} added gallery social review '{$post->title}' ({$post->rating}/5 from {$post->social_platform}).", user: $request->user());

        return redirect()
            ->route('gallery.index')
            ->with('status_message', "Gallery item '{$post->title}' added.");
    }

    public function updateGalleryPost(Request $request, GalleryPost $galleryPost): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Gallery'), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'tag' => ['required', 'string', 'max:60'],
            'service_name' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'customer_name' => ['required', 'string', 'max:255'],
            'social_platform' => ['required', 'string', Rule::in(GalleryPost::SOCIAL_PLATFORMS)],
            'social_handle' => ['nullable', 'string', 'max:120'],
            'social_post_url' => ['nullable', 'url', 'max:500'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'customer_quote' => ['required', 'string', 'max:1000'],
            'posted_at_label' => ['nullable', 'string', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $imagePath = $galleryPost->image_path;
        if ($request->hasFile('photo')) {
            $stored = $request->file('photo')->store('gallery-posts', 'public');
            $imagePath = '/storage/'.$stored;
        }

        $galleryPost->update([
            'title' => trim($validated['title']),
            'tag' => trim($validated['tag']),
            'service_name' => trim((string) ($validated['service_name'] ?? '')) ?: null,
            'image_path' => $imagePath,
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'customer_name' => trim($validated['customer_name']),
            'social_platform' => $validated['social_platform'],
            'social_handle' => trim((string) ($validated['social_handle'] ?? '')) ?: null,
            'social_post_url' => trim((string) ($validated['social_post_url'] ?? '')) ?: null,
            'rating' => (int) $validated['rating'],
            'customer_quote' => trim($validated['customer_quote']),
            'posted_at_label' => trim((string) ($validated['posted_at_label'] ?? '')) ?: $galleryPost->posted_at_label,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $galleryPost->is_active,
        ]);

        $this->auditService->log('user', "{$request->user()->name} updated gallery social review '{$galleryPost->title}'.", user: $request->user());

        return redirect()
            ->route('gallery.index')
            ->with('status_message', "Gallery item '{$galleryPost->title}' updated.");
    }

    public function destroyGalleryPost(Request $request, GalleryPost $galleryPost): RedirectResponse
    {
        abort_unless($request->user()->hasModuleAccess('Gallery'), 403);

        if (str_starts_with($galleryPost->image_path, '/storage/gallery-posts/')) {
            $rel = ltrim(str_replace('/storage/', '', $galleryPost->image_path), '/');
            Storage::disk('public')->delete($rel);
        }

        $title = $galleryPost->title;
        $galleryPost->delete();

        $this->auditService->log('user', "{$request->user()->name} removed gallery item '{$title}'.", user: $request->user());

        return redirect()
            ->route('gallery.index')
            ->with('status_message', "Gallery item '{$title}' deleted.");
    }
}
