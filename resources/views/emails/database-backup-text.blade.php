{{ $shopName }} — Automated Database Off-Site Backup

Hello Administrator,

An automated off-site database backup has been generated and attached to this email.

BACKUP SUMMARY
- Snapshot: {{ $backup->name }}
- File Name: {{ $backup->filename }}
- File Size: {{ $backup->size_label }}
- Database Engine: {{ $databaseDriver }}
- Off-site Channel: {{ strtoupper($channel) }}
- Trigger Source: {{ $triggerSource }}
- Generated At: {{ now()->format('j M Y, g:i A T') }}
- Retention Policy: {{ $retentionDays }} Days

RESTORATION INSTRUCTIONS
Store the attached snapshot in a secure archive. To restore your system, upload this file through Backup & Restore in the admin console or copy it into your database directory.

Regards,
{{ $shopName }} Automated System
