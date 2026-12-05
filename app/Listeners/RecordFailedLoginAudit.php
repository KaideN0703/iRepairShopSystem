<?php

namespace App\Listeners;

use App\Services\AuditService;
use Illuminate\Auth\Events\Failed;

class RecordFailedLoginAudit
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    public function handle(Failed $event): void
    {
        $email = is_array($event->credentials) && isset($event->credentials['email'])
            ? (string) $event->credentials['email']
            : 'unknown account';

        $this->auditService->log(
            category: 'login',
            actionText: "Failed sign-in attempt ({$email})",
            actorName: $email,
            user: null,
            ipAddress: request()->ip(),
        );
    }
}
