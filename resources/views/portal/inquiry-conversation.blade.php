<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('color-scheme');
                document.querySelector('meta[name="color-scheme"]').content = saved === 'dark' ? 'dark' : 'light';
            } catch (e) {}
        })();
    </script>
    <title>Inquiry {{ $inquiry->reference_number }} — iRepair Gadget Service Center</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700&family=Hanken+Grotesk:wght@400;500;600&display=swap">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- avoid-ai-design-ignore: SD9: Intentional iRepair Bench Paper ground (#F4F2ED) matching app.css shop tokens --}}
<body class="m-0 theme-aware font-sans text-[15px] leading-[1.5]">
@php
    $lastMessageId = (int) ($inquiry->messages->last()?->id ?? 0);
@endphp
<div class="min-h-screen flex flex-col"
     x-data="{
         lastMessageId: {{ $lastMessageId }},
         newMessages: [],
         status: @js($inquiry->status),
         statusLabels: @js(\App\Models\Inquiry::CUSTOMER_STATUS_LABELS),
         draft: '',
         sending: false,
         errorMsg: '',
         attachPreview: '',
         otherTyping: false,
         otherTypingName: '',
         isTypingSent: false,
         lastTypingPingAt: 0,
         stopTypingTimer: null,
         pollTimer: null,
         csrfToken: @js(csrf_token()),
         init() {
             this.$nextTick(() => this.scrollToBottom());
             this.pollTimer = setInterval(() => {
                 if (!document.hidden) this.poll();
             }, 2500);
             document.addEventListener('visibilitychange', () => {
                 if (!document.hidden) this.poll();
             });
             window.addEventListener('pagehide', () => this.stopTyping());
         },
         scrollToBottom() {
             const box = this.$refs.thread;
             if (box) box.scrollTop = box.scrollHeight;
         },
         handleFile(e) {
             const file = e.target.files && e.target.files[0];
             if (!file) { this.attachPreview = ''; return; }
             const reader = new FileReader();
             reader.onload = (ev) => { this.attachPreview = ev.target.result; };
             reader.readAsDataURL(file);
         },
         sendTypingState(isTyping) {
             fetch('{{ route('inquiry.conversation.typing', ['token' => $token]) }}', {
                 method: 'POST',
                 keepalive: !isTyping,
                 headers: {
                     'Content-Type': 'application/json',
                     'Accept': 'application/json',
                     'X-CSRF-TOKEN': this.csrfToken
                 },
                 body: JSON.stringify({ typing: isTyping })
             }).catch(() => {});
         },
         notifyTyping() {
             if (this.draft.trim().length === 0) {
                 this.stopTyping();
                 return;
             }
             const now = Date.now();
             if (!this.isTypingSent || (now - this.lastTypingPingAt) >= 2500) {
                 this.isTypingSent = true;
                 this.lastTypingPingAt = now;
                 this.sendTypingState(true);
             }
             clearTimeout(this.stopTypingTimer);
             this.stopTypingTimer = setTimeout(() => this.stopTyping(), 3000);
         },
         stopTyping() {
             clearTimeout(this.stopTypingTimer);
             this.stopTypingTimer = null;
             if (this.isTypingSent) {
                 this.isTypingSent = false;
                 this.lastTypingPingAt = 0;
                 this.sendTypingState(false);
             }
         },
         async poll() {
             try {
                 const res = await fetch('{{ route('inquiry.conversation.poll', ['token' => $token]) }}?after=' + this.lastMessageId, {
                     headers: { 'Accept': 'application/json' }
                 });
                 if (!res.ok) return;
                 const data = await res.json();
                 this.status = data.status;
                 const wasTyping = this.otherTyping;
                 this.otherTyping = Boolean(data.typing);
                 this.otherTypingName = data.typing_name || 'iRepairShop Staff';
                 let shouldScroll = !wasTyping && this.otherTyping;
                 if (Array.isArray(data.messages) && data.messages.length) {
                     const existingIds = new Set(this.newMessages.map(m => m.id));
                     for (const m of data.messages) {
                         if (!existingIds.has(m.id)) {
                             this.newMessages.push(m);
                             this.lastMessageId = Math.max(this.lastMessageId, m.id);
                             shouldScroll = true;
                         }
                     }
                 }
                 if (shouldScroll) {
                     this.$nextTick(() => this.scrollToBottom());
                 }
             } catch (e) {}
         },
         async sendReply(e) {
             if (this.sending) { e.preventDefault(); return; }
             const hasText = this.draft.trim().length > 0;
             const hasFile = this.$refs.fileInput && this.$refs.fileInput.files.length > 0;
             if (!hasText && !hasFile) {
                 e.preventDefault();
                 this.errorMsg = 'Write a message or attach a photo before sending.';
                 return;
             }
             this.stopTyping();
             this.errorMsg = '';
             this.sending = true;
         }
     }">

    @include('portal.partials.header', ['active' => 'inquiry'])
    @include('partials.toast')

    <main id="portal-main" class="w-full max-w-[920px] mx-auto px-4 sm:px-5 pt-6 pb-12 flex flex-col gap-4 flex-1">
        @if(session('inquiry_submitted'))
            <div role="status" class="px-4 py-3 rounded-lg bg-[var(--status-success-bg)] text-[var(--status-success-fg)] border border-[var(--border-panel)] text-sm font-medium">
                {{ session('inquiry_submitted') }} Our staff will review your inquiry and reply as soon as possible.
            </div>
        @endif

        @if(session('inquiry_reply_sent'))
            <div role="status" class="px-4 py-3 rounded-lg bg-[var(--status-success-bg)] text-[var(--status-success-fg)] border border-[var(--border-panel)] text-sm font-medium">
                {{ session('inquiry_reply_sent') }}
            </div>
        @endif

        {{-- INQUIRY SUMMARY CARD --}}
        <section class="panel p-5 flex flex-col gap-3" aria-label="Inquiry summary">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                        <span class="font-semibold text-[var(--link-amber)] tabular-nums">{{ $inquiry->reference_number }}</span>
                        <span class="hint">{{ $inquiry->issue_category }}</span>
                    </div>
                    <h1 class="hd text-2xl sm:text-[26px] leading-[1.15] mt-1 mb-0">{{ $inquiry->deviceFullName() }}</h1>
                </div>

                <div class="flex flex-col items-start sm:items-end gap-2 shrink-0">
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#111] text-[#F5A623] border border-[#353028] font-bold text-xs" x-text="statusLabels[status] ?? status">
                        {{ \App\Models\Inquiry::CUSTOMER_STATUS_LABELS[$inquiry->status] ?? $inquiry->status }}
                    </span>
                    <a href="{{ route('portal.track') }}" class="text-xs font-semibold text-[var(--link-amber)] hover:underline">
                        Track another repair or inquiry
                    </a>
                </div>
            </div>

            @if($inquiry->messages->first()?->message !== $inquiry->problem_description)
                <p class="m-0 text-sm text-[var(--ink-primary)] bg-[var(--surface-subtle)] border border-[var(--border-row)] rounded-lg px-3.5 py-2.5 whitespace-pre-line">{{ $inquiry->problem_description }}</p>
            @endif

            @if($canShowRepairTracking)
                <div class="px-4 py-3 rounded-lg bg-[var(--status-warn-bg)] border border-[var(--accent-amber)]/35 text-sm flex flex-wrap items-center justify-between gap-3">
                    <span><strong>Repair Ticket:</strong> {{ $inquiry->convertedRepair->trackingReference() }} ({{ $inquiry->convertedRepair->portalStatusLabel() }})</span>
                    <a href="{{ route('portal.track', ['ref' => $inquiry->convertedRepair->trackingReference()]) }}"
                       class="btn btn-p text-xs">
                        Track repair
                    </a>
                </div>
            @elseif($inquiry->isConverted() && $inquiry->convertedRepair)
                <p class="hint m-0 text-sm">Your repair is registered. Contact the shop if you need the tracking reference.</p>
            @endif
        </section>

        {{-- CONVERSATION HISTORY --}}
        <section class="panel p-5 flex flex-col gap-3.5 flex-1 min-h-0" aria-label="Conversation history">
            <h2 class="hd text-lg m-0">Messages</h2>

            <div x-ref="thread"
                 class="flex flex-col gap-3.5 min-h-[260px] max-h-[56dvh] overflow-y-auto py-2 px-1"
                 role="log"
                 aria-live="polite"
                 tabindex="0">
                @foreach($inquiry->messages as $msg)
                    @php $isCustomer = $msg->sender_type === 'customer'; @endphp
                    <div class="flex flex-col gap-1 max-w-[88%] {{ $isCustomer ? 'self-end items-end' : 'self-start items-start' }}">
                        <div class="flex items-center gap-2 hint text-xs">
                            <span class="font-medium">{{ $isCustomer ? 'You' : 'iRepairShop Staff' }}</span>
                            <span class="tabular-nums">{{ $msg->created_at?->format('M j, Y g:i A') }}</span>
                        </div>
                        <div class="px-4 py-2.5 rounded-xl text-sm leading-relaxed whitespace-pre-wrap {{ $isCustomer ? 'bg-[var(--status-warn-bg)] text-[var(--ink-primary)] border border-[var(--accent-amber)]/30 rounded-br-sm' : 'bg-[#111] text-white border border-[#353028] rounded-bl-sm' }}">{{ $msg->message }}</div>
                        @foreach($msg->attachments as $att)
                            @php $attUrl = route('inquiry.conversation.attachment', ['token' => $token, 'attachment' => $att->id]); @endphp
                            <a href="{{ $attUrl }}" target="_blank" rel="noopener" class="mt-1 block">
                                <img src="{{ $attUrl }}" alt="{{ $att->original_filename }}" class="max-w-[220px] max-h-[180px] object-cover rounded-lg border border-[var(--border-panel)]">
                            </a>
                        @endforeach
                    </div>
                @endforeach

                <template x-for="msg in newMessages" :key="msg.id">
                    <div class="flex flex-col gap-1 max-w-[88%]"
                         :class="msg.sender_type === 'customer' ? 'self-end items-end' : 'self-start items-start'">
                        <div class="flex items-center gap-2 hint text-xs">
                            <span class="font-medium" x-text="msg.sender_type === 'customer' ? 'You' : msg.sender_name"></span>
                            <span class="tabular-nums" x-text="msg.timestamp"></span>
                        </div>
                        <div class="px-4 py-2.5 rounded-xl text-sm leading-relaxed whitespace-pre-wrap"
                             :class="msg.sender_type === 'customer' ? 'bg-[var(--status-warn-bg)] text-[var(--ink-primary)] border border-[var(--accent-amber)]/30 rounded-br-sm' : 'bg-[#111] text-white border border-[#353028] rounded-bl-sm'"
                             x-text="msg.message"></div>
                        <template x-for="att in msg.attachments" :key="att.id">
                            <a :href="att.url" target="_blank" rel="noopener" class="mt-1 block">
                                <img :src="att.url" :alt="att.name" class="max-w-[220px] max-h-[180px] object-cover rounded-lg border border-[var(--border-panel)]">
                            </a>
                        </template>
                    </div>
                </template>

                {{-- LIVE TYPING INDICATOR --}}
                <div x-show="otherTyping"
                     x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100 translate-y-0"
                     x-transition:leave-end="opacity-0 translate-y-1"
                     class="flex flex-col gap-1 self-start items-start"
                     role="status"
                     aria-live="polite">
                    <div class="hint text-xs font-medium">
                        <span x-text="otherTypingName"></span> is typing
                    </div>
                    <div class="px-4 py-2.5 rounded-xl rounded-bl-sm bg-[#111] text-[#F5A623] border border-[#353028] inline-flex items-center">
                        <span class="typing-dots" aria-hidden="true">
                            <span class="typing-dot"></span>
                            <span class="typing-dot"></span>
                            <span class="typing-dot"></span>
                        </span>
                    </div>
                </div>
            </div>

            {{-- MESSAGE COMPOSER --}}
            <form action="{{ route('inquiry.conversation.reply', ['token' => $token]) }}"
                  method="POST"
                  enctype="multipart/form-data"
                  @submit="sendReply($event)"
                  class="pt-3.5 border-t border-[var(--border-row)] flex flex-col gap-3">
                @csrf
                <div x-show="errorMsg" x-cloak role="alert" class="px-3.5 py-2.5 rounded-lg bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs font-semibold" x-text="errorMsg"></div>

                @if($errors->any())
                    <div role="alert" class="px-3.5 py-2.5 rounded-lg bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs font-semibold">
                        {{ $errors->first() }}
                    </div>
                @endif

                <div>
                    <label for="cust-reply" class="font-semibold text-[13px] block mb-1">Reply to iRepairShop Staff</label>
                    <textarea id="cust-reply"
                              name="message"
                              x-model="draft"
                              rows="3"
                              enterkeyhint="send"
                              aria-describedby="cust-reply-hint"
                              @input="notifyTyping()"
                              @blur="stopTyping()"
                              @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); if (!$event.isComposing && $event.keyCode !== 229) $event.target.form?.requestSubmit(); }"
                              class="input-box"
                              placeholder="Type your reply or follow-up question..."></textarea>
                    <p id="cust-reply-hint" class="hint text-xs mt-1 mb-0">Press Enter to send, or Shift+Enter for a new line.</p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <input id="cust-att" name="attachment" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only peer" x-ref="fileInput" @change="handleFile($event)">
                        <label for="cust-att" class="btn btn-q text-xs cursor-pointer peer-focus-visible:outline-[3px] peer-focus-visible:outline-[var(--accent-amber-deep)] peer-focus-visible:outline-offset-2">
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="m21 15-5-5L5 19"/></svg>
                            <span x-text="attachPreview ? 'Change photo' : 'Attach photo'"></span>
                        </label>
                        <div x-show="attachPreview" x-cloak class="flex items-center gap-2">
                            <img :src="attachPreview" alt="Selected photo preview" class="w-10 h-10 object-cover rounded border border-[var(--border-panel)]">
                            <button type="button"
                                    class="text-xs text-[var(--status-danger-fg)] hover:bg-[var(--status-danger-bg)] font-semibold px-2.5 min-h-[36px] rounded bg-transparent border-0 cursor-pointer"
                                    @click="attachPreview = ''; $refs.fileInput.value = ''">
                                Remove
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-p px-6 h-11 text-sm" :disabled="sending" x-text="sending ? 'Sending...' : 'Send reply'">
                        Send reply
                    </button>
                </div>
            </form>
        </section>
    </main>
</div>
</body>
</html>
