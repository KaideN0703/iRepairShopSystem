@extends('layouts.staff')
@section('title', 'Backup and restore')
@section('crumb', 'Backup and restore')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-6"
      x-data="{
          destination: 'Local',
          showSettings: false,
          autoChannel: @js($autoChannel)
      }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Backup and restore</h1>
        </div>
    </header>

    @if($confirmBackup)
        <div role="alertdialog" aria-labelledby="backup-confirm-msg" class="px-4 py-3.5 rounded-lg bg-[var(--status-warn-bg)] border border-[var(--accent-amber-deep)] flex flex-wrap gap-3 items-center justify-between no-print">
            <div class="flex items-center gap-2.5">
                <svg class="w-5 h-5 text-[var(--link-amber)] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <span id="backup-confirm-msg" class="font-semibold text-[var(--status-warn-fg)]">
                    Restore the database from snapshot &ldquo;{{ $confirmBackup->name }}&rdquo;? All changes made since then will be overwritten.
                </span>
            </div>
            <span class="flex gap-2.5">
                <a href="{{ route('backups.index') }}" class="btn btn-q">Cancel</a>
                <form action="{{ route('backups.restore', $confirmBackup) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-p">Confirm restore</button>
                </form>
            </span>
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 items-start no-print">
    {{-- CARD 1: CREATE A BACKUP SNAPSHOT --}}
    <section class="panel p-6 flex flex-col gap-4">
        <div class="flex items-center justify-between pb-3 border-b border-[var(--border-row)]">
            <div>
                <h2 class="hd h2 text-lg m-0">Create backup snapshot</h2>
                <p class="hint text-xs m-0">Generate an immediate database copy to protect your records.</p>
            </div>
        </div>

        <form action="{{ route('backups.store') }}" method="POST" class="flex flex-col gap-4">
            @csrf
            <input type="hidden" name="destination" :value="destination">

            <div class="fld">
                <span class="text-xs font-semibold text-[var(--ink-primary)]">Choose storage destination</span>
                <div class="flex flex-wrap gap-2.5" role="group" aria-label="Backup storage destination">
                    <button type="button"
                            class="tab-pill"
                            :aria-pressed="(destination === 'Local').toString()"
                            :class="destination === 'Local' ? 'active' : ''"
                            @click="destination = 'Local'">
                        Local storage
                    </button>
                    <button type="button"
                            class="tab-pill"
                            :aria-pressed="(destination === 'Email').toString()"
                            :class="destination === 'Email' ? 'active' : ''"
                            @click="destination = 'Email'">
                        Email attachment (Off-site)
                    </button>
                    <button type="button"
                            class="tab-pill"
                            :aria-pressed="(destination === 'S3').toString()"
                            :class="destination === 'S3' ? 'active' : ''"
                            @click="destination = 'S3'">
                        Amazon S3 Cloud
                    </button>
                </div>
                <div class="text-xs text-[var(--ink-muted)] mt-1">
                    <span x-show="destination === 'Local'">
                        Saves a complete snapshot file directly to the local server database storage.
                    </span>
                    <span x-show="destination === 'Email'" x-cloak>
                        Packages snapshot and dispatches it directly to your off-site inbox (<strong>{{ $autoEmail }}</strong>).
                    </span>
                    <span x-show="destination === 'S3'" x-cloak>
                        Uploads snapshot to your Amazon S3 bucket.
                        @if($s3Configured)
                            <span class="text-[var(--status-success-fg)] font-semibold">(S3 disk active)</span>
                        @else
                            <span class="text-[var(--link-amber)] font-medium">(No AWS keys in .env; will safely fallback to email attachment)</span>
                        @endif
                    </span>
                </div>
            </div>

            <div class="flex items-center justify-between gap-3 flex-wrap pt-1 border-t border-[var(--border-row)]">
                <span class="text-xs text-[var(--ink-muted)]">Snapshot creates within 1&ndash;3 seconds.</span>
                <button type="submit" class="btn btn-p">
                    Back up now
                </button>
            </div>
        </form>
    </section>

    {{-- CARD 2: AUTOMATED DAILY DISASTER RECOVERY --}}
    <section class="panel p-6 flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-[var(--border-row)]">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-[var(--status-success-bg)] flex items-center justify-center text-[var(--status-success-fg)]" aria-hidden="true">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 00-9.78 2.096A4.001 4.001 0 003 15z"/>
                    </svg>
                </div>
                <div>
                    <h2 class="hd h2 m-0 text-lg">Automated daily off-site backups</h2>
                    <p class="hint text-xs m-0">Runs automatically in the background to protect against server failure.</p>
                </div>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                @if($autoEnabled)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-[var(--status-success-bg)] text-[var(--status-success-fg)]">
                        <span class="w-2 h-2 rounded-full bg-[var(--status-success-fg)]" aria-hidden="true"></span>
                        Active &middot; Daily at {{ $autoTime }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-[var(--surface-muted-pill)] text-[var(--ink-muted)]">
                        <span class="w-2 h-2 rounded-full bg-[var(--border-input)]" aria-hidden="true"></span>
                        Schedule Disabled
                    </span>
                @endif
                <button type="button"
                        class="btn btn-q min-h-[38px] text-xs px-3"
                        :aria-expanded="showSettings.toString()"
                        @click="showSettings = !showSettings">
                    <span x-text="showSettings ? 'Hide settings' : 'Configure schedule'"></span>
                </button>
            </div>
        </div>

        {{-- 3 SUMMARY TILES --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div class="bg-[var(--surface-subtle)] border border-[var(--border-panel)] rounded-lg p-3.5">
                <div class="text-xs text-[var(--ink-muted)] font-semibold">Schedule</div>
                <div class="text-sm font-bold text-[var(--ink-primary)] mt-1">
                    {{ $autoEnabled ? 'Daily at ' . $autoTime : 'Disabled' }}
                </div>
                <div class="text-xs text-[var(--ink-muted)] mt-1">Retains past {{ $retentionDays }} days</div>
            </div>
            <div class="bg-[var(--surface-subtle)] border border-[var(--border-panel)] rounded-lg p-3.5">
                <div class="text-xs text-[var(--ink-muted)] font-semibold">Off-site destination</div>
                <div class="text-sm font-bold text-[var(--ink-primary)] mt-1">
                    {{ match($autoChannel) { 'email' => 'Email attachment', 's3' => 'Amazon S3 Cloud', 'both' => 'S3 + Email', default => 'Email' } }}
                </div>
                <div class="text-xs text-[var(--ink-muted)] mt-1 break-all">{{ $autoEmail }}</div>
            </div>
            <div class="bg-[var(--surface-subtle)] border border-[var(--border-panel)] rounded-lg p-3.5">
                <div class="text-xs text-[var(--ink-muted)] font-semibold">Last automated run</div>
                <div class="text-sm font-bold mt-1">
                    @if($lastStatus === 'Success')
                        <span class="text-[var(--status-success-fg)] inline-flex items-center gap-1">
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                            Success
                        </span>
                    @elseif($lastStatus === 'Failed')
                        <span class="text-[var(--status-danger-fg)] inline-flex items-center gap-1">
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                            Failed
                        </span>
                    @else
                        <span class="text-[var(--ink-muted)] font-normal">Awaiting initial run</span>
                    @endif
                </div>
                <div class="text-xs text-[var(--ink-muted)] mt-1">
                    {{ $lastRunAt ? \Carbon\Carbon::parse($lastRunAt)->diffForHumans() : 'Scheduled daily' }}
                    @if($lastError)
                        <div class="text-xs text-[var(--status-danger-fg)] break-words mt-1">{{ $lastError }}</div>
                    @endif
                </div>
            </div>
        </div>

        {{-- SETTINGS FORM (COLLAPSIBLE) --}}
        <div x-show="showSettings" x-cloak class="pt-4 border-t border-[var(--border-row)]">
            <form action="{{ route('backups.settings') }}" method="POST" class="flex flex-col gap-4">
                @csrf
                <input type="hidden" name="backup_auto_channel" :value="autoChannel">

                <label class="flex items-center gap-2 min-h-[44px] cursor-pointer font-semibold text-sm text-[var(--ink-primary)]">
                    <input type="checkbox"
                           name="backup_auto_enabled"
                           value="1"
                           class="w-4 h-4 accent-[var(--status-success-fg)]"
                           {{ $autoEnabled ? 'checked' : '' }}>
                    Enable automated daily off-site backups
                </label>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="fld">
                        <label for="b-time" class="text-xs font-semibold text-[var(--ink-primary)]">Scheduled daily time (24-hour)</label>
                        <input class="input-box" id="b-time" name="backup_auto_time" type="time" value="{{ $autoTime }}" required>
                        <span class="hint text-xs mt-1">Recommended during low-traffic off hours (e.g. 02:00 AM).</span>
                    </div>

                    <div class="fld">
                        <label for="b-retention" class="text-xs font-semibold text-[var(--ink-primary)]">Retention period (days)</label>
                        <input class="input-box" id="b-retention" name="backup_retention_days" type="number" min="1" max="365" value="{{ $retentionDays }}" required>
                        <span class="hint text-xs mt-1">Local snapshots older than this period are automatically pruned.</span>
                    </div>
                </div>

                <div class="fld">
                    <span class="text-xs font-semibold text-[var(--ink-primary)] mb-1.5 block">Primary off-site storage channel</span>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Off-site storage channel">
                        <button type="button"
                                class="tab-pill"
                                :aria-pressed="(autoChannel === 'email').toString()"
                                :class="autoChannel === 'email' ? 'active' : ''"
                                @click="autoChannel = 'email'">
                            Email Attachment (Gmail SMTP)
                        </button>
                        <button type="button"
                                class="tab-pill"
                                :aria-pressed="(autoChannel === 's3').toString()"
                                :class="autoChannel === 's3' ? 'active' : ''"
                                @click="autoChannel = 's3'">
                            Amazon S3 Cloud
                        </button>
                        <button type="button"
                                class="tab-pill"
                                :aria-pressed="(autoChannel === 'both').toString()"
                                :class="autoChannel === 'both' ? 'active' : ''"
                                @click="autoChannel = 'both'">
                            Both (Amazon S3 + Email)
                        </button>
                    </div>
                </div>

                <div class="fld">
                    <label for="b-email" class="text-xs font-semibold text-[var(--ink-primary)]">Off-site recipient email address</label>
                    <input class="input-box" id="b-email" name="backup_auto_email" type="email" autocomplete="email" spellcheck="false" value="{{ $autoEmail }}" required>
                    <span class="hint text-xs mt-1">Disaster recovery snapshots will be dispatched to this mailbox.</span>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="submit" class="btn btn-p">
                        Save automated backup settings
                    </button>
                </div>
            </form>
        </div>
    </section>
    </div>

    {{-- CARD 3: SAVED BACKUPS LIST --}}
    <section class="panel" aria-labelledby="saved-backups-heading">
        <div class="ph flex items-center justify-between">
            <h2 id="saved-backups-heading" class="hd h2 text-base">Saved backups &amp; recovery snapshots</h2>
            <span class="text-xs text-[var(--ink-muted)] font-medium">{{ $backups->count() }} total {{ Str::plural('snapshot', $backups->count()) }}</span>
        </div>
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="saved-backups-heading">
            <table class="shop-table min-w-[760px]">
                <caption class="visually-hidden">Saved backup snapshots</caption>
                <thead>
                    <tr>
                        <th scope="col">Snapshot</th>
                        <th scope="col">Created</th>
                        <th scope="col">Destination</th>
                        <th scope="col">Size</th>
                        <th scope="col" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($backups as $bk)
                        @php
                            $destBadgeClass = match (true) {
                                str_contains($bk->destination, 'Email') && str_contains($bk->destination, 'S3') => 'bg-[var(--surface-selected)] text-[var(--link-amber)]',
                                str_contains($bk->destination, 'Email') => 'bg-[var(--status-success-bg)] text-[var(--status-success-fg)]',
                                str_contains($bk->destination, 'Cloud') || str_contains($bk->destination, 'S3') => 'bg-[var(--status-warn-bg)] text-[var(--link-amber)]',
                                default => 'bg-[var(--surface-muted-pill)] text-[var(--ink-primary)]',
                            };
                        @endphp
                        <tr>
                            <td>
                                <span class="font-semibold text-[var(--ink-primary)] block">{{ $bk->name }}</span>
                                <span class="text-xs text-[var(--ink-muted)] font-mono">{{ $bk->filename }}</span>
                            </td>
                            <td class="text-sm text-[var(--ink-muted)] whitespace-nowrap">{{ $bk->created_at?->format('M j, Y g:i A') ?? 'Saved snapshot' }}</td>
                            <td>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-semibold {{ $destBadgeClass }}">
                                    {{ $bk->destination }}
                                </span>
                            </td>
                            <td class="text-sm text-[var(--ink-primary)] font-medium whitespace-nowrap">{{ $bk->size_label }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('backups.download', $bk) }}"
                                       download
                                       data-no-skeleton
                                       class="sb inline-flex items-center gap-1"
                                       title="Download snapshot file to your local computer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                        </svg>
                                        Download
                                    </a>
                                    <a href="{{ route('backups.index', ['confirm_restore' => $bk->id]) }}"
                                       class="sb text-[var(--link-amber)]"
                                       title="Restore database from this snapshot">
                                        Restore
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-6 hint">No backups saved yet. Choose a destination above and click Back up now.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</main>
@endsection
