<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Auth\Events\Logout;

class RecordUserLogoutAudit
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    public function handle(Logout $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $this->auditService->log(
            category: 'login',
            actionText: 'Signed out',
            actorName: $event->user->name,
            user: $event->user,
            ipAddress: request()->ip(),
        );
    }
}
