@extends('layouts.staff')
@section('title', 'Customer Inquiries')
@section('crumb', 'Inquiries')

@section('content')
@php
    $authUser = auth()->user();
    $hasSelectedQuery = request()->filled('inquiry');
    $statusLabels = [
        '' => 'All (' . $counts['all'] . ')',
        \App\Models\Inquiry::STATUS_NEW => 'New (' . $counts[\App\Models\Inquiry::STATUS_NEW] . ')',
        \App\Models\Inquiry::STATUS_WAITING_FOR_CUSTOMER => 'Waiting Customer (' . $counts[\App\Models\Inquiry::STATUS_WAITING_FOR_CUSTOMER] . ')',
        \App\Models\Inquiry::STATUS_WAITING_FOR_STAFF => 'Waiting Staff (' . $counts[\App\Models\Inquiry::STATUS_WAITING_FOR_STAFF] . ')',
        \App\Models\Inquiry::STATUS_CONVERTED_TO_REPAIR => 'Converted (' . $counts[\App\Models\Inquiry::STATUS_CONVERTED_TO_REPAIR] . ')',
        \App\Models\Inquiry::STATUS_CLOSED => 'Closed (' . $counts[\App\Models\Inquiry::STATUS_CLOSED] . ')',
    ];
    $lastMessageId = (int) ($activeInquiry?->messages->last()?->id ?? 0);
@endphp

<main class="flex-1 min-w-0 flex flex-col h-[calc(100dvh-3.5rem)] overflow-hidden"
      x-data="{
          lastMessageId: {{ $lastMessageId }},
          newMessages: [],
          status: @js($activeInquiry?->status ?? ''),
          draft: '',
          sending: false,
          errorMsg: '',
          attachPreview: '',
          otherTyping: false,
          otherTypingName: '',
          isTypingSent: false,
          lastTypingPingAt: 0,
          stopTypingTimer: null,
          convertModal: false,
          convertDevices: @js($activeInquiry ? [[
              'type' => in_array($activeInquiry->device_type, ['Phone', 'Tablet', 'Laptop'], true) ? $activeInquiry->device_type : 'Phone',
              'brand_model' => trim($activeInquiry->device_brand.' '.$activeInquiry->device_model),
              'problem_description' => $activeInquiry->problem_description,
          ]] : []),
          addConvertDevice() {
              this.convertDevices.push({
                  type: 'Phone',
                  brand_model: '',
                  problem_description: '',
              });
          },
          removeConvertDevice(idx) {
              if (this.convertDevices.length > 1) {
                  this.convertDevices.splice(idx, 1);
              }
          },
          csrfToken: @js(csrf_token()),
          init() {
              this.$nextTick(() => this.scrollToBottom());
              @if($activeInquiry)
                  setInterval(() => {
                      if (!document.hidden) this.poll();
                  }, 2500);
                  document.addEventListener('visibilitychange', () => {
                      if (!document.hidden) this.poll();
                  });
                  window.addEventListener('pagehide', () => this.stopTyping());
              @endif
          },
          scrollToBottom() {
              const el = this.$refs.thread;
              if (el) el.scrollTop = el.scrollHeight;
          },
          handleFile(e) {
              const file = e.target.files && e.target.files[0];
              if (!file) { this.attachPreview = ''; return; }
              const reader = new FileReader();
              reader.onload = (ev) => { this.attachPreview = ev.target.result; };
              reader.readAsDataURL(file);
          },
          sendTypingState(isTyping) {
              @if($activeInquiry)
              fetch('{{ route('inquiries.typing', $activeInquiry) }}', {
                  method: 'POST',
                  keepalive: !isTyping,
                  headers: {
                      'Content-Type': 'application/json',
                      'Accept': 'application/json',
                      'X-CSRF-TOKEN': this.csrfToken
                  },
                  body: JSON.stringify({ typing: isTyping })
              }).catch(() => {});
              @endif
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
              @if($activeInquiry)
              try {
                  const res = await fetch('{{ route('inquiries.poll', $activeInquiry) }}?after=' + this.lastMessageId, {
                      headers: { 'Accept': 'application/json' }
                  });
                  if (!res.ok) return;
                  const data = await res.json();
                  this.status = data.status;
                  const wasTyping = this.otherTyping;
                  this.otherTyping = Boolean(data.typing);
                  this.otherTypingName = data.typing_name || @js($activeInquiry->customer_name);
                  let shouldScroll = !wasTyping && this.otherTyping;
                  if (Array.isArray(data.messages) && data.messages.length) {
                      const seen = new Set(this.newMessages.map(m => m.id));
                      for (const m of data.messages) {
                          if (!seen.has(m.id)) {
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
              @endif
          },
          submitReply(e) {
              if (this.sending) { e.preventDefault(); return; }
              const hasText = this.draft.trim().length > 0;
              const hasFile = this.$refs.staffFile && this.$refs.staffFile.files.length > 0;
              if (!hasText && !hasFile) {
                  e.preventDefault();
                  this.errorMsg = 'Enter a reply or attach a photo.';
                  return;
              }
              this.stopTyping();
              this.errorMsg = '';
              this.sending = true;
          }
      }">

    @if($errors->any())
        <div role="alert" class="mx-4 mt-3 px-4 py-2 rounded-lg bg-[#F7D9D3] text-[#6E1D12] text-sm font-semibold shrink-0">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-[336px_1fr]">
        {{-- LEFT: INQUIRY INBOX --}}
        <section class="{{ $hasSelectedQuery ? 'hidden lg:flex' : 'flex' }} flex-col min-h-0 lg:border-r border-[var(--border-panel)] bg-[var(--surface-panel)]" aria-label="Inquiry inbox">
            <div class="p-3.5 border-b border-[var(--border-panel)] flex flex-col gap-2.5 shrink-0">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <h1 class="hd text-base m-0">Inquiries</h1>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-[var(--surface-muted-pill)] text-[var(--ink-muted)] tabular-nums">{{ $counts['all'] }}</span>
                    </div>
                    @if($search !== '' || $statusFilter !== '')
                        <a href="{{ route('inquiries.index') }}" class="text-xs lk">Reset</a>
                    @endif
                </div>

                <form action="{{ route('inquiries.index') }}" method="GET" class="flex gap-1.5">
                    @if($statusFilter !== '')
                        <input type="hidden" name="status" value="{{ $statusFilter }}">
                    @endif
                    <label for="inq-search" class="visually-hidden">Search inquiries</label>
                    <input id="inq-search"
                           type="search"
                           name="q"
                           value="{{ $search }}"
                           class="input-box h-9 text-xs"
                           placeholder="Search name, INQ-#, device">
                    <button type="submit" class="btn btn-q h-9 px-3 text-xs shrink-0">Go</button>
                </form>

                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5" role="navigation" aria-label="Filter inquiries by status">
                    @foreach($statusLabels as $statusVal => $statusText)
                        <a href="{{ route('inquiries.index', array_filter(['status' => $statusVal !== '' ? $statusVal : null, 'q' => $search !== '' ? $search : null])) }}"
                           class="px-2.5 py-1 rounded-full text-[11px] font-semibold whitespace-nowrap no-underline border transition-colors {{ $statusFilter === $statusVal ? 'bg-[#111] text-white border-[#111]' : 'bg-[var(--surface-subtle)] text-[var(--ink-muted)] border-[var(--border-row)] hover:text-[var(--ink-primary)]' }}">
                            {{ $statusText }}
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="flex-1 overflow-y-auto divide-y divide-[var(--border-row)]">
                @forelse($inquiries as $inq)
                    @php
                        $isSelected = $activeInquiry && $activeInquiry->id === $inq->id;
                        $isUnread = $inq->isUnreadForUser($authUser);
                        $latestMsg = $inq->messages->last();
                    @endphp
                    <a href="{{ route('inquiries.index', array_filter(['inquiry' => $inq->id, 'q' => $search ?: null, 'status' => $statusFilter ?: null])) }}"
                       @if($isSelected) aria-current="true" @endif
                       class="block px-3.5 py-3 no-underline transition-colors border-l-4 {{ $isSelected ? 'bg-[var(--surface-selected)] border-l-[#F5A623]' : 'border-l-transparent hover:bg-[var(--surface-hover)]' }}">
                        <div class="flex items-start gap-2.5">
                            <span class="w-8 h-8 rounded-full bg-[#111] text-[#F5A623] border border-[#353028] font-bold text-[11px] inline-flex items-center justify-center shrink-0 mt-0.5">
                                {{ $inq->initials() }}
                            </span>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-sm text-[var(--ink-primary)] truncate flex items-center gap-1.5">
                                        @if($isUnread)
                                            <span class="w-2 h-2 rounded-full bg-[#F5A623] shrink-0" title="Unread"></span>
                                        @endif
                                        <span class="truncate">{{ $inq->customer_name }}</span>
                                    </span>
                                    <span class="hint text-[11px] shrink-0 tabular-nums">{{ $inq->last_activity_at?->diffForHumans(short: true) }}</span>
                                </div>
                                <div class="flex items-center gap-1.5 text-xs mt-0.5 min-w-0">
                                    <span class="font-semibold text-[var(--link-amber)] shrink-0">{{ $inq->reference_number }}</span>
                                    <span class="text-[var(--ink-muted)] truncate">{{ $inq->deviceFullName() }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2 mt-1.5">
                                    <p class="hint text-xs truncate m-0 flex-1">{{ $latestMsg ? $latestMsg->message : $inq->problem_description }}</p>
                                    <span class="{{ $inq->chipClass() }} text-[10px] py-0 px-1.5 shrink-0">{{ $inq->status }}</span>
                                </div>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="p-6 text-center hint text-sm">No matching inquiries.</div>
                @endforelse
            </div>
        </section>

        {{-- RIGHT: FULL-WIDTH CONVERSATION WORKSPACE --}}
        <section class="{{ $hasSelectedQuery || $activeInquiry ? 'flex' : 'hidden lg:flex' }} flex-col min-h-0 bg-[var(--surface-app)]" aria-label="Active conversation">
            @if($activeInquiry)
                <header class="px-4 sm:px-6 py-3 border-b border-[var(--border-panel)] bg-[var(--surface-panel)] flex flex-wrap items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        <a href="{{ route('inquiries.index', array_filter(['q' => $search ?: null, 'status' => $statusFilter ?: null])) }}"
                           class="btn btn-q h-9 px-2.5 text-xs lg:hidden shrink-0">
                            &larr; Inbox
                        </a>
                        <span class="w-9 h-9 rounded-full bg-[#111] text-[#F5A623] border border-[#353028] font-bold text-xs hidden sm:inline-flex items-center justify-center shrink-0">
                            {{ $activeInquiry->initials() }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="hd text-base text-[var(--ink-primary)] truncate">{{ $activeInquiry->customer_name }}</h2>
                                <span class="text-xs font-semibold text-[var(--link-amber)]">{{ $activeInquiry->reference_number }}</span>
                                <span class="{{ $activeInquiry->chipClass() }} text-[10px] py-0 px-2" x-text="status">{{ $activeInquiry->status }}</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-[var(--ink-muted)] mt-0.5">
                                <span class="font-medium text-[var(--ink-primary)]">{{ $activeInquiry->deviceFullName() }}</span>
                                <span>{{ $activeInquiry->issue_category }}</span>
                                <span class="tabular-nums">{{ $activeInquiry->customer_phone }}</span>
                                <span class="truncate">{{ $activeInquiry->customer_email }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap shrink-0">
                        @if($activeInquiry->isConverted() && $activeInquiry->convertedRepair)
                            <a href="{{ route('repairs.show', $activeInquiry->convertedRepair) }}" class="btn btn-p h-9 px-3.5 text-xs">
                                Open Repair {{ $activeInquiry->convertedRepair->ticket_number }}
                            </a>
                        @else
                            @if($activeInquiry->canConvertToRepair() && $authUser->can('create', \App\Models\RepairTicket::class))
                                <button type="button" class="btn btn-p h-9 px-3.5 text-xs" @click="convertModal = true">
                                    Convert to Repair
                                </button>
                                <a href="{{ route('inquiries.convert', $activeInquiry) }}" class="btn btn-q h-9 px-3 text-xs">
                                    Full Intake
                                </a>
                            @endif
                            @if($activeInquiry->status === \App\Models\Inquiry::STATUS_CLOSED)
                                <form action="{{ route('inquiries.status', $activeInquiry) }}" method="POST" class="m-0">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ \App\Models\Inquiry::STATUS_WAITING_FOR_STAFF }}">
                                    <button type="submit" class="btn btn-q h-9 px-3 text-xs">Reopen Inquiry</button>
                                </form>
                            @else
                                <form action="{{ route('inquiries.status', $activeInquiry) }}" method="POST" class="m-0">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ \App\Models\Inquiry::STATUS_CLOSED }}">
                                    <button type="submit" class="btn btn-q h-9 px-3 text-xs text-[var(--status-danger-fg)]">Close Inquiry</button>
                                </form>
                            @endif
                        @endif
                    </div>
                </header>

                <div x-ref="thread"
                     class="flex-1 overflow-y-auto px-4 sm:px-6 py-5 flex flex-col gap-4"
                     role="log"
                     aria-live="polite"
                     tabindex="0">
                    @foreach($activeInquiry->messages as $msg)
                        @php $isStaff = $msg->sender_type === 'staff'; @endphp
                        <div class="flex flex-col gap-1 max-w-[82%] sm:max-w-[70%] {{ $isStaff ? 'self-end items-end' : 'self-start items-start' }}">
                            <div class="flex items-center gap-2 hint text-[11px]">
                                <span class="font-medium">{{ $msg->sender_name }}</span>
                                <span class="tabular-nums">{{ $msg->created_at?->format('M j, g:i A') }}</span>
                            </div>
                            <div class="px-4 py-2.5 rounded-xl text-sm leading-relaxed whitespace-pre-wrap {{ $isStaff ? 'bg-[#111] text-white border border-[#2A2A2A] rounded-br-sm' : 'bg-[var(--surface-panel)] border border-[var(--border-panel)] text-[var(--ink-primary)] rounded-bl-sm' }}">{{ $msg->message }}</div>
                            @foreach($msg->attachments as $att)
                                @php $attUrl = route('inquiries.attachments.show', ['inquiry' => $activeInquiry->id, 'attachment' => $att->id]); @endphp
                                <a href="{{ $attUrl }}" target="_blank" rel="noopener" class="mt-1 block">
                                    <img src="{{ $attUrl }}" alt="{{ $att->original_filename }}" class="max-w-[260px] max-h-[200px] object-cover rounded-lg border border-[var(--border-panel)]">
                                </a>
                            @endforeach
                        </div>
                    @endforeach

                    <template x-for="msg in newMessages" :key="msg.id">
                        <div class="flex flex-col gap-1 max-w-[82%] sm:max-w-[70%]"
                             :class="msg.sender_type === 'staff' ? 'self-end items-end' : 'self-start items-start'">
                            <div class="flex items-center gap-2 hint text-[11px]">
                                <span class="font-medium" x-text="msg.sender_name"></span>
                                <span class="tabular-nums" x-text="msg.timestamp"></span>
                            </div>
                            <div class="px-4 py-2.5 rounded-xl text-sm leading-relaxed whitespace-pre-wrap"
                                 :class="msg.sender_type === 'staff' ? 'bg-[#111] text-white border border-[#2A2A2A] rounded-br-sm' : 'bg-[var(--surface-panel)] border border-[var(--border-panel)] text-[var(--ink-primary)] rounded-bl-sm'"
                                 x-text="msg.message"></div>
                            <template x-for="att in msg.attachments" :key="att.id">
                                <a :href="att.url" target="_blank" rel="noopener" class="mt-1 block">
                                    <img :src="att.url" :alt="att.name" class="max-w-[260px] max-h-[200px] object-cover rounded-lg border border-[var(--border-panel)]">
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
                        <div class="hint text-[11px] font-medium">
                            <span x-text="otherTypingName"></span> is typing
                        </div>
                        <div class="px-4 py-2.5 rounded-xl rounded-bl-sm bg-[var(--surface-panel)] border border-[var(--border-panel)] text-[var(--accent-amber)] inline-flex items-center">
                            <span class="typing-dots" aria-hidden="true">
                                <span class="typing-dot"></span>
                                <span class="typing-dot"></span>
                                <span class="typing-dot"></span>
                            </span>
                        </div>
                    </div>
                </div>

                {{-- BOTTOM COMPOSER --}}
                <form action="{{ route('inquiries.messages.store', $activeInquiry) }}"
                      method="POST"
                      enctype="multipart/form-data"
                      @submit="submitReply($event)"
                      class="px-4 sm:px-6 py-3.5 border-t border-[var(--border-panel)] bg-[var(--surface-panel)] flex flex-col gap-2 shrink-0">
                    @csrf
                    <div x-show="errorMsg" x-cloak role="alert" class="px-3 py-1.5 rounded bg-[#F7D9D3] text-[#6E1D12] text-xs font-semibold" x-text="errorMsg"></div>

                    <div class="flex items-end gap-2.5">
                        <div class="flex-1 min-w-0">
                            <label for="staff-reply-box" class="visually-hidden">Reply to customer</label>
                            <textarea id="staff-reply-box"
                                      name="message"
                                      x-model="draft"
                                      rows="2"
                                      enterkeyhint="send"
                                      @input="notifyTyping()"
                                      @blur="stopTyping()"
                                      @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); if (!$event.isComposing && $event.keyCode !== 229) $event.target.form?.requestSubmit(); }"
                                      class="input-box min-h-[48px] max-h-[140px]"
                                      placeholder="Reply to {{ $activeInquiry->customer_name }}..."></textarea>
                        </div>
                        <input id="staff-att-input" name="attachment" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-ref="staffFile" @change="handleFile($event)">
                        <label for="staff-att-input" class="btn btn-q h-11 px-3.5 text-xs cursor-pointer shrink-0">
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="m21 15-5-5L5 19"/></svg>
                            <span>Photo</span>
                        </label>
                        <button type="submit" class="btn btn-p h-11 px-5 text-xs sm:text-sm shrink-0" :disabled="sending" x-text="sending ? 'Sending...' : 'Send'">
                            Send
                        </button>
                    </div>

                    <div x-show="attachPreview" x-cloak class="flex items-center gap-2.5 pt-1">
                        <img :src="attachPreview" alt="Attachment preview" class="w-10 h-10 object-cover rounded border border-[var(--border-panel)]">
                        <button type="button" class="text-xs text-[#9A2A14] font-semibold bg-transparent border-0 cursor-pointer" @click="attachPreview = ''; $refs.staffFile.value = ''">Remove photo</button>
                    </div>
                </form>
            @else
                <div class="flex-1 flex flex-col items-center justify-center p-8 text-center">
                    <div class="w-12 h-12 rounded-full bg-[var(--surface-panel)] border border-[var(--border-panel)] flex items-center justify-center mb-3 text-[var(--ink-muted)]" aria-hidden="true">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    </div>
                    <h2 class="hd text-lg m-0 text-[var(--ink-primary)]">Select an inquiry</h2>
                    <p class="hint text-xs mt-1 max-w-xs">Choose a customer conversation from the inbox to view details and reply.</p>
                </div>
            @endif
        </section>
    </div>

    @if($activeInquiry && ! $activeInquiry->isConverted() && $activeInquiry->canConvertToRepair() && $authUser->can('create', \App\Models\RepairTicket::class))
        @php
            $convertInitialAddress = $activeInquiry->customer?->structuredAddressPayload() ?? [];
        @endphp
        <dialog x-modal="convertModal"
                @close="convertModal = false"
                closedby="any"
                aria-labelledby="convert-inq-title"
                class="shop-dialog shop-dialog--wide border-t-4 border-t-[#F5A623]">
            <form action="{{ route('inquiries.convert.store', $activeInquiry) }}" method="POST" class="p-6 flex flex-col gap-4">
                @csrf
                <div class="flex items-start justify-between gap-2 flex-wrap">
                    <div>
                        <h2 id="convert-inq-title" class="hd text-2xl m-0">Convert {{ $activeInquiry->reference_number }} to Repair</h2>
                        <p class="hint text-xs mt-1 mb-0">Creates one repair reference number for all listed devices (each with its own individual repair status).</p>
                    </div>
                    <a href="{{ route('inquiries.convert', $activeInquiry) }}" class="sb text-xs">Open full intake page</a>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="fld">
                        <label for="conv-name">Customer name</label>
                        <input id="conv-name" name="name" type="text" class="input-box" value="{{ $activeInquiry->customer_name }}" required>
                    </div>
                    <div class="fld">
                        <label for="conv-mobile">Mobile number</label>
                        <input id="conv-mobile" name="mobile" type="tel" class="input-box" value="{{ $activeInquiry->customer_phone }}" required>
                    </div>
                    <div class="fld sm:col-span-2">
                        <label for="conv-email">Email</label>
                        <input id="conv-email" name="email" type="email" class="input-box" value="{{ $activeInquiry->customer_email }}" required>
                    </div>
                </div>

                <x-philippine-address-picker
                    id-prefix="conv-addr"
                    :initial="$convertInitialAddress"
                    :required="true"
                    heading="Customer Address" />

                <div class="flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-sm">Devices in this repair</span>
                        <button type="button" class="btn btn-q h-8 px-3 text-xs" @click="addConvertDevice()">Add another device</button>
                    </div>

                    <template x-for="(cDev, cIdx) in convertDevices" :key="cIdx">
                        <div class="border border-[#E3DFD5] rounded-lg p-3.5 bg-[#FBFAF7] flex flex-col gap-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-xs uppercase tracking-wider text-[var(--ink-muted)]" x-text="'Device ' + (cIdx + 1)"></span>
                                <button type="button" class="sb text-xs text-[#9A2A14]" x-show="convertDevices.length > 1" @click="removeConvertDevice(cIdx)">Remove</button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <div class="fld">
                                    <label :for="'cd-type-' + cIdx">Type</label>
                                    <select :id="'cd-type-' + cIdx" :name="`devices[${cIdx}][type]`" class="input-box" x-model="cDev.type" required>
                                        <option value="Phone">Phone</option>
                                        <option value="Tablet">Tablet</option>
                                        <option value="Laptop">Laptop</option>
                                    </select>
                                </div>
                                <div class="fld sm:col-span-2">
                                    <label :for="'cd-bm-' + cIdx">Brand &amp; model</label>
                                    <input :id="'cd-bm-' + cIdx" :name="`devices[${cIdx}][brand_model]`" type="text" class="input-box" x-model="cDev.brand_model" required>
                                </div>
                            </div>
                            <div class="fld">
                                <label :for="'cd-prob-' + cIdx">Problem reported</label>
                                <textarea :id="'cd-prob-' + cIdx" :name="`devices[${cIdx}][problem_description]`" rows="2" class="input-box" x-model="cDev.problem_description" required></textarea>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex justify-end gap-2.5 pt-2">
                    <button type="button" class="btn btn-q" @click="convertModal = false">Cancel</button>
                    <button type="submit" class="btn btn-p">Convert &amp; create repair ticket</button>
                </div>
            </form>
        </dialog>
    @endif
</main>
@endsection
