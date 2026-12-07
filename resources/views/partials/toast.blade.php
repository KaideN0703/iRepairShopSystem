@php
    $initialToasts = [];

    if (session('status_message')) {
        $msg = (string) session('status_message');
        $isDelete = (bool) preg_match('/\b(deleted|has been deleted|removed from|returned to stock)\b/i', $msg);
        $isAdd = (bool) preg_match('/added|created|registered|filed|saved|recorded|released|updated/i', $msg);
        $initialToasts[] = [
            'id' => 'init_' . uniqid(),
            'type' => $isDelete ? 'delete' : ($isAdd ? 'success' : 'info'),
            'title' => '',
            'message' => $msg,
            'duration' => 4500,
        ];
    }

    if (session('error_message')) {
        $initialToasts[] = [
            'id' => 'init_' . uniqid(),
            'type' => 'error',
            'title' => '',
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
     class="toast-region no-print"
     x-data="toastManager(@js($initialToasts))">
    <div class="visually-hidden" aria-live="polite" x-text="liveAnnouncement"></div>
    <template x-for="toast in toasts" :key="toast.id">
        <div class="toast-item"
             :data-type="toast.type"
             x-transition:enter="toast-enter"
             x-transition:enter-start="toast-enter-start"
             x-transition:enter-end="toast-enter-end"
             x-transition:leave="toast-leave"
             x-transition:leave-start="toast-enter-end"
             x-transition:leave-end="toast-enter-start"
             @mouseenter="pauseToast(toast)"
             @mouseleave="resumeToast(toast)"
             @focusin="captureFocusBeforeToast(); pauseToast(toast)"
             @focusout="resumeToast(toast)"
             :role="toast.type === 'error' ? 'alert' : 'status'">
            <span class="toast-icon" aria-hidden="true">
                <template x-if="toast.type === 'success'"><x-icon name="circle-check" /></template>
                <template x-if="toast.type === 'delete'"><x-icon name="trash-2" /></template>
                <template x-if="toast.type === 'error'"><x-icon name="circle-alert" /></template>
                <template x-if="toast.type === 'warning'"><x-icon name="triangle-alert" /></template>
                <template x-if="toast.type === 'info'"><x-icon name="info" /></template>
            </span>
            <div class="toast-text">
                <p class="toast-title" x-show="toast.title" x-text="toast.title"></p>
                <p class="toast-message" :class="toast.title ? '' : 'is-main'" x-text="toast.message"></p>
            </div>
            <button type="button"
                    data-toast-close
                    @click="removeToast(toast.id, $event.detail === 0)"
                    class="toast-close"
                    aria-label="Dismiss notification">
                <x-icon name="x" />
            </button>
        </div>
    </template>
</div>
