Automated Database Off-Site Backup

Hello Administrator,

An automated off-site database backup has been generated and attached to this email.

BACKUP SUMMARY
- Snapshot: {!! $backup->name !!}
- File Name: {!! $backup->filename !!}
- File Size: {!! $backup->size_label !!}
- Database Engine: {!! $databaseDriver !!}
- Off-site Channel: {!! strtoupper($channel) !!}
- Trigger Source: {!! $triggerSource !!}
- Timestamp: {!! now('Asia/Manila')->format('M j, Y · g:i A') !!} (PHT)
- Retention Policy: {!! $retentionDays !!} Days

RESTORATION INSTRUCTIONS
Store the attached snapshot in a secure archive. To restore your system, restore this file through Backup and restore in the admin console or copy it into your database directory.

@include('emails.partials.text-footer')
