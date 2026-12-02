@php
    $initialToasts = [];

    if (session('status_message')) {
        $msg = (string) session('status_message');
        $isDelete = (bool) preg_match('/\b(deleted|has been deleted|removed from|returned to stock)\b/i', $msg);
        $isAdd = (bool) preg_match('/added|created|registered|filed|saved|recorded|released|updated/i', $msg);
        $initialToasts[] = [
            'id' => 'init_' . uniqid(),
            'type' => $isDelete ? 'delete' : ($isAdd ? 'success' : 'info'),
            'title' => $isDelete ? 'Item Removed' : ($isAdd ? 'Action Completed' : 'Success'),
            'message' => $msg,
            'duration' => 4500,
        ];
    }

    if (session('error_message')) {
        $initialToasts[] = [
            'id' => 'init_' . uniqid(),
            'type' => 'error',
            'title' => 'Attention',
            'message' => (string) session('error_message'),
            'duration' => 6000,
        ];
    }

    if ($errors->any() && ! session('error_message')) {
        $initialToasts[] = [
            'id' => 'init_' . uniqid(),
            'type' => 'error',
            'title' => 'Please check the form',
            'message' => (string) $errors->first(),
            'duration' => 6000,
        ];
    }

    if (session('portal_sent') && ! session('status_message')) {
        $initialToasts[] = [
            'id' => 'init_' . uniqid(),
            'type' => 'success',
            'title' => 'Message Sent',
            'message' => 'Your message was sent. The shop will reply here during business hours.',
            'duration' => 4500,
        ];
    }

    if (session('portal_empty_msg')) {
        $initialToasts[] = [
            'id' => 'init_' . uniqid(),
            'type' => 'warning',
            'title' => 'Message Empty',
            'message' => 'Please write a message or attach a photo before sending.',
            'duration' => 4500,
        ];
    }

    if (session('portal_error') && ! session('error_message')) {
        $initialToasts[] = [
            'id' => 'init_' . uniqid(),
            'type' => 'error',
            'title' => 'Ticket Search',
            'message' => (string) session('portal_error'),
            'duration' => 5000,
        ];
    }
@endphp

<div id="toast-container"
     role="region"
     aria-label="Notifications"
     class="fixed top-5 right-5 z-[99999] flex flex-col gap-2.5 pointer-events-none w-full max-w-[380px] px-4 sm:px-0 no-print"
     x-data="toastManager(@js($initialToasts))">
    <div class="visually-hidden" aria-live="polite" x-text="liveAnnouncement"></div>
    <template x-for="toast in toasts" :key="toast.id">
        <div class="pointer-events-auto bg-white rounded-xl shadow-[0_12px_30px_-6px_rgba(0,0,0,0.14),0_6px_12px_-4px_rgba(0,0,0,0.08)] border border-[#E3DFD5] overflow-hidden flex flex-col transition-all duration-300"
             :class="{
                 'border-l-4 border-l-[#17502F]': toast.type === 'success',
                 'border-l-4 border-l-[#9A2A14]': toast.type === 'delete' || toast.type === 'error',
                 'border-l-4 border-l-[#C77700]': toast.type === 'warning' || toast.type === 'info'
             }"
             x-transition:enter="transition ease-out duration-300 transform"
             x-transition:enter-start="opacity-0 translate-y-3 sm:translate-y-0 sm:translate-x-4 scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:translate-x-0 scale-100"
             x-transition:leave="transition ease-in duration-200 transform"
             x-transition:leave-start="opacity-100 translate-y-0 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             @mouseenter="pauseToast(toast)"
             @mouseleave="resumeToast(toast)"
             @focusin="captureFocusBeforeToast(); pauseToast(toast)"
             @focusout="resumeToast(toast)"
             :role="toast.type === 'error' ? 'alert' : 'status'">

            <div class="p-3.5 flex items-start gap-3">
                {{-- ICON BADGE --}}
                <div class="w-8 h-8 rounded-full shrink-0 flex items-center justify-center"
                     :class="{
                         'bg-[#DDF0E3] text-[#17502F]': toast.type === 'success',
                         'bg-[#FEE2E2] text-[#9A2A14]': toast.type === 'delete' || toast.type === 'error',
                         'bg-[#FFF3DA] text-[#8A5200]': toast.type === 'warning' || toast.type === 'info'
                     }">
                    <template x-if="toast.type === 'success'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 6L9 17l-5-5"/>
                        </svg>
                    </template>
                    <template x-if="toast.type === 'delete'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6"/>
                        </svg>
                    </template>
                    <template x-if="toast.type === 'error'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                    </template>
                    <template x-if="toast.type === 'warning'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                        </svg>
                    </template>
                    <template x-if="toast.type === 'info'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
                        </svg>
                    </template>
                </div>

                {{-- MESSAGE CONTENT --}}
                <div class="flex-1 min-w-0 pt-0.5">
                    <div class="text-[13px] font-bold text-[#15211D] leading-tight" x-text="toast.title"></div>
                    <div class="text-[13px] text-[#4F5D56] mt-1 leading-snug break-words" x-text="toast.message"></div>
                </div>

                {{-- CLOSE BUTTON --}}
                <button type="button"
                        data-toast-close
                        @click="removeToast(toast.id, $event.detail === 0)"
                        class="text-[#4F5D56] hover:text-[#15211D] hover:bg-[#F4F2ED] min-w-[36px] min-h-[36px] flex items-center justify-center rounded-md transition-colors cursor-pointer bg-transparent border-0"
                        aria-label="Dismiss notification">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>

            {{-- PROGRESS COUNTDOWN BAR --}}
            <div class="h-[2.5px] w-full bg-[#EFECE5] overflow-hidden" aria-hidden="true">
                <div class="h-full transition-all duration-75 ease-linear"
                     :style="'width: ' + toast.progress + '%;'"
                     :class="{
                         'bg-[#17502F]': toast.type === 'success',
                         'bg-[#9A2A14]': toast.type === 'delete' || toast.type === 'error',
                         'bg-[#C77700]': toast.type === 'warning' || toast.type === 'info'
                     }">
                </div>
            </div>
        </div>
    </template>
</div>
