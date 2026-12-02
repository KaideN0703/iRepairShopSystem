<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Auth\Events\Login;

class RecordUserLoginAudit
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $this->auditService->log(
            category: 'login',
            actionText: 'Signed in',
            actorName: $event->user->name,
            user: $event->user,
            ipAddress: request()->ip(),
        );
    }
}
