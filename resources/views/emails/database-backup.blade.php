@extends('emails.layouts.plain')

@section('title', $shopName . ' — Automated Database Off-Site Backup')

@section('content')
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Hello Administrator,
</p>

<p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
    An automated off-site database backup for <strong>{{ $shopName }}</strong> has been successfully generated and attached to this email. This off-site copy protects your repair records, customer accounts, inventory, and invoices against local server hardware failures.
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; border-top: 1px solid #E5E7EB; margin: 0 0 20px;">
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB; width: 38%;">Backup Snapshot</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $backup->name }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">File Name</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 13px; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $backup->filename }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">File Size</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 500; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $backup->size_label }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Database Engine</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $databaseDriver }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Off-site Channel</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ strtoupper($channel) }} (Secure Attachment)</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Trigger Source</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $triggerSource }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Timestamp</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ now()->format('j M Y, g:i A T') }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Retention Policy</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $retentionDays }} Days</td>
    </tr>
</table>

<div style="padding: 14px 16px; background-color: #F9FAFB; border: 1px solid #E5E7EB; border-radius: 6px; margin: 0 0 20px;">
    <div style="font-size: 13px; font-weight: 600; color: #111827; margin-bottom: 4px;">Restoration Instructions:</div>
    <div style="font-size: 13px; color: #4B5563; line-height: 1.5;">
        Save the attached snapshot file in your secure off-site archive. To restore your system after hardware replacement, upload this file through <em>Backup &amp; Restore</em> in the admin console, or copy it directly to your application's database storage path.
    </div>
</div>

<p style="margin: 0 0 20px; font-size: 13px; color: #6B7280;">
    Automated off-site backup schedules and recipients can be adjusted at any time in the <strong>Backup and restore</strong> module.
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Regards,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }} Automated System</span>
</p>
@endsection
