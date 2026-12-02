<?php

namespace App\Console\Commands;

use App\Models\ShopSetting;
use App\Services\BackupService;
use Illuminate\Console\Command;

class RunOffsiteBackupCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:offsite
                            {--channel= : Delivery channel (email, s3, both)}
                            {--email= : Recipient email address for off-site backup attachment}
                            {--force : Force backup execution even if automated backups are disabled in settings}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run automated off-site database backup uploaded to cloud storage or dispatched via email attachment';

    public function handle(BackupService $backupService): int
    {
        $enabled = (bool) ShopSetting::getValue('backup_auto_enabled', '1');
        $force = (bool) $this->option('force');

        if (! $enabled && ! $force) {
            $this->warn('Automated off-site backups are currently disabled in shop settings. Pass --force to execute manually.');

            return self::SUCCESS;
        }

        $channel = $this->option('channel') ? (string) $this->option('channel') : null;
        $email = $this->option('email') ? (string) $this->option('email') : null;

        $this->info('Starting automated off-site database backup...');

        $result = $backupService->runOffsiteBackup(
            channel: $channel,
            recipientEmail: $email,
            actor: null,
            triggerSource: 'Automated Daily Schedule',
        );

        if ($result['success']) {
            $this->info("SUCCESS: {$result['message']}");

            return self::SUCCESS;
        }

        $this->error("ERROR: {$result['message']}");

        return self::FAILURE;
    }
}
