<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('color-scheme');
                document.querySelector('meta[name="color-scheme"]').content = saved === 'dark' ? 'dark' : 'light';
            } catch (e) {}
        })();
    </script>
    <title>Track your repair — iRepair Gadget Service Center</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700&family=Hanken+Grotesk:wght@400;500;600&display=swap">
    @include('partials.skeleton-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- avoid-ai-design-ignore: SD9: Intentional iRepair Bench Paper ground (#F4F2ED) matching app.css shop tokens --}}
<body class="m-0 theme-aware font-sans text-[15px] leading-[1.5]">
<div class="min-h-screen flex flex-col relative"
     x-data="{
         activeTab: @js($tab),
         draft: '',
         attachPreview: '',
         lightbox: null,
         confirmDecision: null,
         decisionSubmitting: false,
         refInput: @js($ref),
         reviewRating: @js((int) old('rating', $ticket?->review?->rating ?? 0)),
         reviewHoverRating: 0,
         reviewFeedback: @js((string) old('feedback', $ticket?->review?->feedback ?? '')),
         reviewConsent: @js((bool) old('publication_consent', $ticket?->review?->publication_consent ?? true)),
         reviewEditing: @js($errors->has('rating') || $errors->has('feedback') || $errors->has('photos') || $errors->has('photos.*')),
         reviewSubmitting: false,
         reviewPhotoError: '',
         reviewSelectedFiles: [],
         removedExistingIds: [],
         ratingDescriptions: {
             1: '1 star — Very Dissatisfied',
             2: '2 stars — Dissatisfied',
             3: '3 stars — Neutral',
             4: '4 stars — Satisfied',
             5: '5 stars — Very Satisfied'
         },
         handleAttachment(e) {
             const file = e.target.files && e.target.files[0];
             if (!file) {
                 this.attachPreview = '';
                 return;
             }
             const reader = new FileReader();
             reader.onload = (ev) => { this.attachPreview = ev.target.result; };
             reader.readAsDataURL(file);
         },
         setReviewRating(val, focusBtn = false) {
             const next = Math.max(1, Math.min(5, val));
             this.reviewRating = next;
             if (focusBtn) {
                 this.$nextTick(() => {
                     const btn = this.$el.querySelector('[data-review-star=\'' + next + '\']');
                     if (btn) btn.focus();
                 });
             }
         },
         async handleReviewPhotos(e, existingCount = 0) {
             this.reviewPhotoError = '';
             const files = Array.from(e.target.files || []);
             const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
             const activeExisting = Math.max(0, existingCount - this.removedExistingIds.length);
             const remainingSlots = Math.max(0, 3 - activeExisting - this.reviewSelectedFiles.length);

             if (files.length > remainingSlots) {
                 this.reviewPhotoError = 'You can attach a maximum of 3 photographs per review.';
             }

             for (const file of files.slice(0, remainingSlots)) {
                 if (!allowedTypes.includes(file.type)) {
                     this.reviewPhotoError = 'Only JPG, JPEG, PNG, and WebP photographs are supported.';
                     continue;
                 }
                 if (file.size > 5 * 1024 * 1024) {
                     this.reviewPhotoError = 'Each photograph must be 5 MB or smaller.';
                     continue;
                 }
                 const processed = await this.compressReviewImage(file);
                 const previewUrl = URL.createObjectURL(processed);
                 this.reviewSelectedFiles.push({ file: processed, name: processed.name, preview: previewUrl });
             }

             this.syncReviewFileInput();
         },
         async compressReviewImage(file) {
             if (file.size <= 1200 * 1024) return file;
             try {
                 const bitmap = await createImageBitmap(file);
                 const maxDim = 1600;
                 const scale = Math.min(1, maxDim / Math.max(bitmap.width, bitmap.height));
                 const w = Math.max(1, Math.round(bitmap.width * scale));
                 const h = Math.max(1, Math.round(bitmap.height * scale));
                 const canvas = document.createElement('canvas');
                 canvas.width = w;
                 canvas.height = h;
                 const ctx = canvas.getContext('2d');
                 if (!ctx) return file;
                 ctx.drawImage(bitmap, 0, 0, w, h);
                 const outType = file.type === 'image/png' ? 'image/png' : (file.type === 'image/webp' ? 'image/webp' : 'image/jpeg');
                 const blob = await new Promise((resolve) => canvas.toBlob(resolve, outType, 0.82));
                 if (!blob || blob.size >= file.size) return file;
                 return new File([blob], file.name, { type: outType });
             } catch {
                 return file;
             }
         },
         removeReviewPhoto(index) {
             const item = this.reviewSelectedFiles[index];
             if (item && item.preview) URL.revokeObjectURL(item.preview);
             this.reviewSelectedFiles.splice(index, 1);
             this.reviewPhotoError = '';
             this.syncReviewFileInput();
         },
         toggleRemoveExistingPhoto(id) {
             const idx = this.removedExistingIds.indexOf(id);
             if (idx === -1) this.removedExistingIds.push(id);
             else this.removedExistingIds.splice(idx, 1);
             this.reviewPhotoError = '';
         },
         syncReviewFileInput() {
             if (!this.$refs.reviewPhotoInput || typeof DataTransfer === 'undefined') return;
             const dt = new DataTransfer();
             this.reviewSelectedFiles.forEach((item) => dt.items.add(item.file));
             this.$refs.reviewPhotoInput.files = dt.files;
         },
         openReviewSection() {
             this.activeTab = 'progress';
             this.$nextTick(() => {
                 const el = document.getElementById('customer-review-section');
                 if (el) {
                     el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                     const star = el.querySelector('[data-review-star=\'1\']');
                     if (star) star.focus();
                 }
             });
         },
         submitConfirmedDecision() {
             if (this.decisionSubmitting) return;
             const decision = this.confirmDecision;
             if (!decision || !this.$refs.decisionForm || !this.$refs.decisionInput) return;
             this.decisionSubmitting = true;
             this.$refs.decisionInput.value = decision;
             this.confirmDecision = null;
             this.$refs.decisionForm.submit();
         }
     }">

    @include('portal.partials.header', ['active' => 'track'])
    @include('partials.skeleton-portal')
    @include('partials.toast')

    <main id="portal-main" class="portal-live-content w-full px-4 sm:px-6 lg:px-8 pt-6 pb-12 flex-1 flex flex-col gap-5">
        @if(! $ticket)
            {{-- FULL-SCREEN TRACK REPAIR SEARCH STAGE --}}
            <div class="w-full min-h-[calc(100dvh-116px)] flex flex-col items-center justify-center gap-10 py-6 sm:py-10">
                {{-- TOP SINGLE-ROW SEARCH BAR --}}
                <search class="w-full max-w-[700px]">
                    <form action="{{ route('portal.track') }}" method="GET" class="flex flex-col gap-3" aria-label="Track your repair or inquiry">
                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                            <div class="relative flex-1">
                                <label for="ref" class="sr-only">Repair reference number</label>
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-[var(--ink-muted)]" aria-hidden="true">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                                </span>
                                <input class="input-box h-12 text-[15px] pl-11 rounded-xl bg-[var(--surface-panel)] shadow-xs"
                                       id="ref"
                                       name="ref"
                                       type="search"
                                       autocorrect="off"
                                       autocapitalize="characters"
                                       spellcheck="false"
                                       enterkeyhint="search"
                                       autocomplete="off"
                                       placeholder="Enter your repair or inquiry reference number (e.g. REP-2026-0001 or INQ-2026-0001)"
                                       x-model="refInput"
                                       required>
                            </div>
                            <button type="submit" class="btn btn-p h-12 px-7 rounded-xl text-[15px] shrink-0">Search</button>
                        </div>

                        @if(session('portal_error'))
                            <div role="alert" class="px-4 py-2.5 rounded-lg bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] font-semibold text-sm text-center">
                                {{ session('portal_error') }}
                            </div>
                        @elseif($tried && ! $isInquiry)
                            <div role="alert" class="px-4 py-2.5 rounded-lg bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] font-semibold text-sm text-center">
                                We could not find a repair with reference {{ $ref }}. Please check your reference number and try again.
                            </div>
                        @endif
                    </form>
                </search>

                @if($tried && $isInquiry)
                    <section class="panel w-full max-w-[700px] p-5" aria-labelledby="verify-repair-heading">
                        <h2 id="verify-repair-heading" class="hd text-xl m-0">Verify your inquiry</h2>
                        <p class="hint mt-1 mb-4">Reference {{ $ref }}</p>
                        @if(session('otp_sent'))
                            <p role="status">If the reference and email match, we sent a verification code.</p>
                            <form action="{{ route('inquiry.track.verify') }}" method="POST" class="fld gap-3" aria-labelledby="verify-repair-heading">
                                @csrf
                                <input type="hidden" name="reference_number" value="{{ $ref }}">
                                <input type="hidden" name="email" value="{{ session('inquiry_verification_email') }}">
                                <label for="inquiry-otp">Six-digit code</label>
                                <input id="inquiry-otp" name="otp" class="input-box" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
                                @error('otp') <p role="alert" class="text-[var(--status-danger-fg)] m-0">{{ $message }}</p> @enderror
                                <button class="btn btn-p self-start">Verify inquiry</button>
                            </form>
                            <form action="{{ route('inquiry.track.otp') }}" method="POST" class="mt-3">
                                @csrf
                                <input type="hidden" name="reference_number" value="{{ $ref }}">
                                <input type="hidden" name="email" value="{{ session('inquiry_verification_email') }}">
                                <button type="submit" class="btn btn-q text-xs">Resend verification code</button>
                            </form>
                        @else
                            <form action="{{ route('inquiry.track.otp') }}" method="POST" class="fld gap-3" aria-labelledby="verify-repair-heading">
                                @csrf
                                <input type="hidden" name="reference_number" value="{{ $ref }}">
                                <label for="inquiry-email-verification">Email used for this inquiry</label>
                                <input id="inquiry-email-verification" name="email" class="input-box" type="email" autocomplete="email" required>
                                @error('email') <p role="alert" class="text-[var(--status-danger-fg)] m-0">{{ $message }}</p> @enderror
                                <button class="btn btn-p self-start">Send verification code</button>
                            </form>
                        @endif
                    </section>
                @else

                {{-- CENTERED HERO BLOCK --}}
                <div class="text-center flex flex-col items-center max-w-[540px] px-2">
                    <div class="w-14 h-14 rounded-2xl bg-[var(--status-warn-bg)] border border-[var(--accent-amber)]/35 text-[var(--link-amber)] inline-flex items-center justify-center mb-5" aria-hidden="true">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                    </div>
                    <h1 id="track-repair-heading" class="hd text-3xl sm:text-[42px] leading-[1.1] tracking-tight m-0">Track your repair</h1>
                    <p class="hint text-sm sm:text-base mt-3 mb-0 leading-relaxed">
                        Enter the <strong class="font-semibold text-[var(--ink-primary)]">reference number</strong> printed on your repair slip or sent to your email.
                    </p>
                </div>

                {{-- 4-COLUMN FEATURE CARDS --}}
                <div class="w-full max-w-[1040px] grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="panel p-5 flex flex-col gap-2.5">
                        <span class="w-9 h-9 rounded-lg bg-[var(--status-warn-bg)] text-[var(--link-amber)] inline-flex items-center justify-center shrink-0" aria-hidden="true">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                        </span>
                        <h2 class="hd text-[15px] m-0">Real-time updates</h2>
                        <p class="hint text-xs leading-relaxed m-0">Follow every bench stage from check-in to pickup as your technician updates your ticket.</p>
                    </div>

                    <div class="panel p-5 flex flex-col gap-2.5">
                        <span class="w-9 h-9 rounded-lg bg-[var(--status-warn-bg)] text-[var(--link-amber)] inline-flex items-center justify-center shrink-0" aria-hidden="true">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8M8 11h8M8 15h5"/></svg>
                        </span>
                        <h2 class="hd text-[15px] m-0">Quote always visible</h2>
                        <p class="hint text-xs leading-relaxed m-0">Review your diagnosis, itemized parts and labor estimate, and approve online before work begins.</p>
                    </div>

                    <div class="panel p-5 flex flex-col gap-2.5">
                        <span class="w-9 h-9 rounded-lg bg-[var(--status-warn-bg)] text-[var(--link-amber)] inline-flex items-center justify-center shrink-0" aria-hidden="true">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <h2 class="hd text-[15px] m-0">Direct reference code</h2>
                        <p class="hint text-xs leading-relaxed m-0">Use one repair order reference to see all devices registered on that visit.</p>
                    </div>

                    <div class="panel p-5 flex flex-col gap-2.5">
                        <span class="w-9 h-9 rounded-lg bg-[var(--status-warn-bg)] text-[var(--link-amber)] inline-flex items-center justify-center shrink-0" aria-hidden="true">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        </span>
                        <h2 class="hd text-[15px] m-0">Contact the shop</h2>
                        <p class="hint text-xs leading-relaxed m-0">Message our team directly, inspect repair photos, and rate your experience once fixed.</p>
                    </div>
                </div>

                {{-- SECONDARY: NEW REPAIR INQUIRY --}}
                <section class="w-full max-w-[1040px] panel p-5 sm:p-6" x-data="{ inquiryOpen: {{ $errors->any() ? 'true' : 'false' }}, inquiryCategory: @js(old('issue_category', '')) }" aria-labelledby="portal-inquiry-heading">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="portal-inquiry-heading" class="hd text-base m-0">Need to ask about a new repair?</h2>
                            <p class="hint text-xs sm:text-sm mt-1 mb-0">Ask if we can fix your device or check part availability before visiting.</p>
                        </div>
                        <button type="button"
                                class="btn btn-q text-xs sm:text-sm px-4 shrink-0"
                                :aria-expanded="inquiryOpen.toString()"
                                aria-controls="portal-inquiry-form"
                                @click="inquiryOpen = !inquiryOpen"
                                x-text="inquiryOpen ? 'Hide inquiry form' : 'Ask about a device'">
                            Ask about a device
                        </button>
                    </div>

                    <form id="portal-inquiry-form"
                          x-show="inquiryOpen"
                          x-cloak
                          action="{{ route('portal.inquiries.store') }}"
                          method="POST"
                          class="mt-5 pt-5 border-t border-[var(--border-row)] grid grid-cols-1 sm:grid-cols-2 gap-3.5"
                          aria-labelledby="portal-inquiry-heading">
                        @csrf

                        <div class="fld">
                            <label for="inq-name">Full name</label>
                            <input id="inq-name"
                                   type="text"
                                   name="name"
                                   class="input-box"
                                   value="{{ old('name') }}"
                                   autocomplete="name"
                                   @error('name') aria-invalid="true" aria-describedby="inq-name-err" @enderror
                                   required>
                            @error('name')
                                <p id="inq-name-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="fld">
                            <label for="inq-phone">Contact number</label>
                            <input id="inq-phone"
                                   type="tel"
                                   inputmode="tel"
                                   name="phone"
                                   class="input-box"
                                   value="{{ old('phone') }}"
                                   placeholder="e.g. 09171234567"
                                   autocomplete="tel"
                                   @error('phone') aria-invalid="true" aria-describedby="inq-phone-err" @enderror
                                   required>
                            @error('phone')
                                <p id="inq-phone-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="fld sm:col-span-2">
                            <label for="inq-email">Email address</label>
                            <input id="inq-email"
                                   type="email"
                                   name="email"
                                   class="input-box"
                                   value="{{ old('email') }}"
                                   placeholder="name@example.com"
                                   autocomplete="email"
                                   autocorrect="off"
                                   autocapitalize="none"
                                   spellcheck="false"
                                   @error('email') aria-invalid="true" aria-describedby="inq-email-err" @enderror
                                   required>
                            @error('email')
                                <p id="inq-email-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="fld sm:col-span-2">
                            <label for="inq-device-type">Device type</label>
                            <select id="inq-device-type" name="device_type" class="input-box" required>
                                @foreach(['Phone', 'Tablet', 'Laptop', 'Other'] as $dType)
                                    <option value="{{ $dType }}" @selected(old('device_type', 'Phone') === $dType)>{{ $dType }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="fld">
                            <label for="inq-brand">Device brand</label>
                            <input id="inq-brand"
                                   type="text"
                                   name="device_brand"
                                   class="input-box"
                                   value="{{ old('device_brand') }}"
                                   placeholder="e.g. Apple, Samsung"
                                   @error('device_brand') aria-invalid="true" aria-describedby="inq-brand-err" @enderror
                                   required>
                            @error('device_brand')
                                <p id="inq-brand-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="fld">
                            <label for="inq-model">Device model</label>
                            <input id="inq-model"
                                   type="text"
                                   name="device_model"
                                   class="input-box"
                                   value="{{ old('device_model') }}"
                                   placeholder="e.g. iPhone 14 Pro"
                                   @error('device_model') aria-invalid="true" aria-describedby="inq-model-err" @enderror
                                   required>
                            @error('device_model')
                                <p id="inq-model-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="fld sm:col-span-2">
                            <label for="inq-category">Issue category</label>
                            <select id="inq-category"
                                    name="issue_category"
                                    x-model="inquiryCategory"
                                    @change="if (inquiryCategory === 'Other Concern') { $nextTick(() => $refs.otherIssueInput?.focus()); }"
                                    class="input-box"
                                    @error('issue_category') aria-invalid="true" aria-describedby="inq-cat-err" @enderror
                                    required>
                                <option value="">Choose an issue category</option>
                                @foreach(\App\Models\Inquiry::ISSUE_CATEGORIES as $cat)
                                    <option value="{{ $cat }}" @selected(old('issue_category') === $cat)>{{ $cat }}</option>
                                @endforeach
                            </select>
                            @error('issue_category')
                                <p id="inq-cat-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="fld sm:col-span-2" x-show="inquiryCategory === 'Other Concern'" x-cloak>
                            <label for="inq-other-issue">Specify other issue</label>
                            <input id="inq-other-issue"
                                   x-ref="otherIssueInput"
                                   type="text"
                                   name="other_issue"
                                   class="input-box"
                                   value="{{ old('other_issue', old('problem_description')) }}"
                                   placeholder="Specify your concern (e.g. speaker not working, camera blur, overheating)"
                                   :required="inquiryCategory === 'Other Concern'"
                                   :disabled="inquiryCategory !== 'Other Concern'"
                                   @error('other_issue') aria-invalid="true" aria-describedby="inq-other-err" @enderror>
                            @error('other_issue')
                                <p id="inq-other-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                            @error('problem_description')
                                <p class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-3 pt-1">
                            <p class="hint text-xs m-0">Final pricing is confirmed after in-person inspection at our shop.</p>
                            <button type="submit" class="btn btn-p">Send repair inquiry</button>
                        </div>
                    </form>
                </section>
                @endif
            </div>
        @else
            @if($order)
                <section class="panel p-5 sm:p-6 flex flex-col gap-4" aria-labelledby="tracking-order-heading">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 id="tracking-order-heading" class="hd text-2xl m-0">Repair order {{ $order->reference_number }}</h1>
                            <p class="hint m-0 mt-1">Received {{ $order->created_at->format('M j, Y') }} · {{ $orderSummary['status'] }}</p>
                        </div>
                        @if(($orderSummary['combined_estimates'] ?? 0) > 0 || ($orderSummary['paid'] ?? 0) > 0)
                            <dl class="flex flex-wrap gap-x-5 gap-y-2 m-0 text-xs">
                                <div>
                                    <dt class="hint">Combined estimates</dt>
                                    <dd class="m-0 font-semibold text-sm tabular-nums">₱{{ number_format(($orderSummary['combined_estimates'] ?? 0) / 100, 2) }}</dd>
                                </div>
                                <div>
                                    <dt class="hint">Paid</dt>
                                    <dd class="m-0 font-semibold text-sm tabular-nums text-[var(--status-success-fg)]">₱{{ number_format(($orderSummary['paid'] ?? 0) / 100, 2) }}</dd>
                                </div>
                                <div>
                                    <dt class="hint">Approved unpaid</dt>
                                    <dd class="m-0 font-semibold text-sm tabular-nums">₱{{ number_format(($orderSummary['approved_unpaid'] ?? 0) / 100, 2) }}</dd>
                                </div>
                                @if(($orderSummary['pending'] ?? 0) > 0)
                                    <div>
                                        <dt class="hint">Pending approval</dt>
                                        <dd class="m-0 font-semibold text-sm tabular-nums text-[var(--status-warn-fg)]">₱{{ number_format(($orderSummary['pending'] ?? 0) / 100, 2) }}</dd>
                                    </div>
                                @endif
                            </dl>
                        @endif
                    </div>
                    <p class="m-0 text-sm">
                        {{ $orderSummary['devices'] }} {{ Str::plural('device', $orderSummary['devices']) }}
                        · {{ $orderSummary['ongoing'] }} ongoing
                        · {{ $orderSummary['ready'] }} ready for pickup
                        · {{ $orderSummary['released'] }} released
                        @if($orderSummary['returns_due'])
                            · {{ $orderSummary['returns_due'] }} available for return
                        @endif
                        @if($orderSummary['returned'])
                            · {{ $orderSummary['returned'] }} returned
                        @endif
                    </p>
                    @if($order->jobs->count() > 1)
                        <ul class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-x-5 list-none m-0 p-0">
                            @foreach($order->jobs as $job)
                                @php
                                    $jobProgress = $job->progressPercent();
                                    $jobNeedsApproval = $job->latestQuotation && $job->latestQuotation->isPending();
                                    $jobBarClass = $job->isReturnOutcome()
                                        ? 'bg-[var(--status-danger-fg)]'
                                        : ($job->isFixed() ? 'bg-[var(--status-success-fg)]' : 'bg-[var(--accent-amber)]');
                                @endphp
                                <li class="flex items-start justify-between gap-3 p-3 rounded-lg border {{ $job->is($ticket) ? 'border-[var(--accent-amber)] bg-[var(--surface-selected)]/40' : 'border-transparent border-t-[var(--border-row)] rounded-none px-0' }}">
                                    <div class="min-w-0 flex-1">
                                        <div class="font-semibold wrap-break-word flex items-center gap-1.5 flex-wrap">
                                            <span>{{ $job->deviceSummaryLabel() }}</span>
                                            <span class="hint text-xs font-normal">(Device {{ $loop->iteration }})</span>
                                            @if($jobNeedsApproval)
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] border border-[var(--accent-amber)]/40">Action needed</span>
                                            @endif
                                        </div>
                                        <div class="flex items-center justify-between gap-2 mt-0.5 text-xs">
                                            <span class="hint">{{ $job->isReturnOutcome() ? ($job->released_at ? 'Returned' : 'Available for return') : $job->portalStatusLabel() }}</span>
                                            <span class="font-semibold tabular-nums text-[var(--ink-primary)] shrink-0">{{ $jobProgress }}%</span>
                                        </div>
                                        <div class="mt-1.5 h-1.5 w-full rounded-full bg-[var(--surface-muted-pill)] overflow-hidden"
                                             role="progressbar"
                                             aria-valuenow="{{ $jobProgress }}"
                                             aria-valuemin="0"
                                             aria-valuemax="100"
                                             aria-label="{{ $job->deviceSummaryLabel() }} progress: {{ $jobProgress }}%">
                                            <div class="h-full rounded-full {{ $jobBarClass }}" style="width: {{ $jobProgress }}%"></div>
                                        </div>
                                    </div>
                                    @if($job->is($ticket))
                                        <span class="text-xs font-semibold text-[var(--status-warn-fg)] shrink-0">Viewing details</span>
                                    @else
                                        <a class="btn btn-q shrink-0" href="{{ route('portal.track', ['ref' => $ref, 'device' => $job->id]) }}" aria-label="View details for device {{ $loop->iteration }}">View details</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
            {{-- FOUND TICKET PORTAL --}}
            @if(session('portal_decision_message'))
                <div role="status" class="px-4 py-3 rounded-lg bg-[var(--status-success-bg)] text-[var(--status-success-fg)] border border-[var(--border-panel)] text-sm font-semibold">
                    {{ session('portal_decision_message') }}
                </div>
            @endif

            @if(session('review_submitted_message'))
                <div role="status" class="px-4 py-3 rounded-lg bg-[var(--status-success-bg)] text-[var(--status-success-fg)] border border-[var(--border-panel)] text-sm font-semibold">
                    {{ session('review_submitted_message') }}
                </div>
            @endif

            @php
                $firstName = explode(' ', trim($ticket->customer?->name ?? 'Customer'))[0];
                $displayQuote = $ticket->latestQuotation ?? $ticket->approvedQuotation;
                $pendingQuote = ($ticket->latestQuotation && $ticket->latestQuotation->isPending()) ? $ticket->latestQuotation : null;
                $quotationAmount = $pendingQuote?->estimated_total ?? $ticket->approved_amount ?? $displayQuote?->estimated_total;
                $finalAmount = $ticket->invoice && ($ticket->invoice->isPaid() || $ticket->isEligibleForPayment()) ? $ticket->invoice->total_due : null;
                // Customer-safe explanation only — never expose internal technician_remarks!
                $explanation = $ticket->customer_explanation
                    ?: ($displayQuote?->recommended_repair ?: 'Our technician has logged your device and will post a plain-language update after inspection.');
                $isPaid = (bool) ($ticket->invoice?->isPaid());
                $isEligibleForReview = $ticket->isEligibleForReview();
                $submittedReview = $ticket->review;
                $progressPercent = $ticket->progressPercent();
                $isReturnOutcome = $ticket->isReturnOutcome();
                $isCompletedTone = ! $isReturnOutcome && $ticket->isFixed();

                $statusBadgeClasses = match (true) {
                    $isReturnOutcome => 'bg-[var(--status-danger-bg)] border-[var(--status-danger-fg)]/25 text-[var(--status-danger-fg)]',
                    $isCompletedTone => 'bg-[var(--status-success-bg)] border-[var(--status-success-fg)]/25 text-[var(--status-success-fg)]',
                    default => 'bg-[var(--status-warn-bg)] border-[var(--accent-amber)]/35 text-[var(--status-warn-fg)]',
                };
                $statusDotClass = match (true) {
                    $isReturnOutcome => 'bg-[var(--status-danger-fg)]',
                    $isCompletedTone => 'bg-[var(--status-success-fg)]',
                    default => 'bg-[var(--accent-amber)]',
                };
                $progressFillClass = match (true) {
                    $isReturnOutcome => 'bg-[var(--status-danger-fg)]',
                    $isCompletedTone => 'bg-[var(--status-success-fg)]',
                    default => 'bg-[var(--accent-amber)]',
                };
                $progressFlow = \App\Models\RepairTicket::FLOW;
                $flowGroup = $ticket->statusGroup();
                $flowIndex = array_search($flowGroup, $progressFlow, true);
                if ($flowGroup === \App\Models\RepairTicket::STATUS_ON_HOLD) {
                    $flowIndex = array_search(\App\Models\RepairTicket::STATUS_IN_PROGRESS, $progressFlow, true);
                }
                $activeDeviceNumber = ($order && $order->jobs->count() > 1)
                    ? ($order->jobs->search(fn ($j) => $j->is($ticket)) + 1)
                    : null;

                $statusTitle = match (true) {
                    $ticket->isReturnOutcome() && $ticket->released_at !== null => 'Device Returned',
                    $ticket->canReturnToCustomer() => 'Available for Return',
                    default => match ($ticket->status) {
                        \App\Models\RepairTicket::STATUS_RECEIVED => 'Device Received',
                        \App\Models\RepairTicket::STATUS_DIAGNOSING => 'Technical Diagnosis',
                        \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL => 'Customer Approval',
                        \App\Models\RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => 'Technician Assignment',
                        \App\Models\RepairTicket::STATUS_ASSIGNED => 'Technician Assigned',
                        \App\Models\RepairTicket::STATUS_IN_PROGRESS => 'Repair in Progress',
                        \App\Models\RepairTicket::STATUS_ON_HOLD => 'Repair on Hold',
                        \App\Models\RepairTicket::STATUS_AWAITING_PARTS => 'Waiting for Parts',
                        \App\Models\RepairTicket::STATUS_QUALITY_CHECK => 'Quality Check',
                        \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP => 'Ready for Pickup',
                        \App\Models\RepairTicket::STATUS_RELEASED => 'Device Released',
                        default => $ticket->portalStatusLabel(),
                    },
                };
                $statusSub = match (true) {
                    $ticket->isReturnOutcome() && $ticket->released_at !== null => 'Your device has been returned. Thank you for visiting iRepair Gadget Service Center.',
                    $ticket->canReturnToCustomer() => 'Visit our counter to collect your device.',
                    default => match ($ticket->status) {
                        \App\Models\RepairTicket::STATUS_RECEIVED => 'We have received your device and queued it for technician inspection.',
                        \App\Models\RepairTicket::STATUS_DIAGNOSING => 'A technician is inspecting your device to prepare your repair estimate.',
                        \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL => 'Your repair estimate is ready. Please review and approve or decline below.',
                        \App\Models\RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => 'Your estimate has been approved. We are assigning a technician to your device.',
                        \App\Models\RepairTicket::STATUS_ASSIGNED => 'A technician has been assigned and will begin repairing your device shortly.',
                        \App\Models\RepairTicket::STATUS_ON_HOLD, \App\Models\RepairTicket::STATUS_AWAITING_PARTS => 'Your repair is temporarily on hold while waiting for parts or confirmation.',
                        \App\Models\RepairTicket::STATUS_QUALITY_CHECK => 'Your repair is finished and undergoing final quality testing.',
                        \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP => 'Quality checks are complete. Your device is ready for pickup at our counter.',
                        \App\Models\RepairTicket::STATUS_RELEASED => 'Your device has been released. Thank you for choosing iRepair Gadget Service Center.',
                        \App\Models\RepairTicket::STATUS_IN_PROGRESS => 'Our technician is actively repairing your device and will update you here.',
                        default => 'Check the repair timeline for the latest update.',
                    },
                };

                $photosByStage = $ticket->photos->keyBy('stage');
                $photoCards = [
                    ['stage' => 'before_front', 'label' => 'Before repair, front'],
                    ['stage' => 'before_back', 'label' => 'Before repair, back'],
                    ['stage' => 'during', 'label' => 'During repair'],
                    ['stage' => 'after', 'label' => 'After repair'],
                ];
            @endphp

            {{-- ABOVE-THE-FOLD PENDING QUOTATION APPROVAL CTA --}}
            @if($pendingQuote)
                <section class="panel p-4 sm:p-5 border-[var(--accent-amber)] bg-[var(--status-warn-bg)] flex flex-wrap items-center justify-between gap-4" aria-label="Pending repair estimate approval">
                    <div class="min-w-0 flex-1">
                        <span class="text-[11px] font-bold uppercase tracking-[0.06em] text-[var(--status-warn-fg)] block">Action required · Estimate v{{ $pendingQuote->version }}</span>
                        <div class="hd text-lg sm:text-xl mt-0.5 text-[var(--ink-primary)] tabular-nums">
                            ₱{{ number_format((float) $pendingQuote->estimated_total, 2) }} — {{ $pendingQuote->recommended_repair }}
                        </div>
                        <p class="hint text-xs mt-0.5 mb-0">Approve to start repair work, or decline with zero repair charges.</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <button type="button" class="btn btn-p text-xs sm:text-sm" @click="confirmDecision = 'Approved'">Approve estimate</button>
                        <button type="button" class="btn btn-q text-xs sm:text-sm text-[var(--status-danger-fg)]" @click="confirmDecision = 'Declined'">Decline</button>
                    </div>
                </section>
            @endif

            {{-- CUSTOMER GREETING STRIP --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="hint text-xs sm:text-sm m-0">Hello, {{ $firstName }}</p>
                    @if($order)
                        <h2 class="hd text-2xl sm:text-[26px] leading-[1.15] mt-0.5 mb-0">{{ $ticket->deviceSummaryLabel() }}</h2>
                    @else
                        <h1 class="hd text-2xl sm:text-[26px] leading-[1.15] mt-0.5 mb-0">{{ $ticket->deviceSummaryLabel() }}</h1>
                    @endif
                </div>
                <a href="{{ route('portal.track') }}" class="btn btn-q text-xs sm:text-sm no-underline shrink-0">Track another repair</a>
            </div>

            {{-- 2-COLUMN CUSTOMER PORTAL LAYOUT --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                {{-- LEFT COLUMN: STATUS, STEPPER, QUOTE, PHOTOS & MESSAGES --}}
                <div class="lg:col-span-8 flex flex-col gap-5 min-w-0">
                    {{-- MAIN TICKET STATUS CARD --}}
                    <section class="panel p-5 sm:p-6 flex flex-col gap-4" aria-label="Repair status">
                        <div>
                            <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[var(--ink-muted)] block">
                                Repair ticket
                                @if($activeDeviceNumber)
                                    · Device {{ $activeDeviceNumber }} of {{ $order->jobs->count() }}
                                @endif
                            </span>
                            <span class="hd text-xl sm:text-[22px] tracking-tight tabular-nums block mt-1 text-[var(--ink-primary)]">{{ $ticket->trackingReference() }}</span>
                            <span class="hint text-sm block mt-0.5">{{ $ticket->deviceSummaryLabel() }}</span>
                        </div>

                        <div class="p-4 sm:p-5 rounded-xl bg-[var(--surface-subtle)] border border-[var(--border-row)] flex flex-col gap-3.5">
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="hd text-base sm:text-[17px] leading-snug m-0 text-[var(--ink-primary)]">{{ $statusTitle }}</h2>
                                <span class="text-[var(--ink-muted)] shrink-0" aria-hidden="true">
                                    @if($isReturnOutcome)
                                        <svg class="w-4 h-4 text-[var(--status-danger-fg)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                    @elseif($isCompletedTone)
                                        <svg class="w-4 h-4 text-[var(--status-success-fg)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                                    @else
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    @endif
                                </span>
                            </div>

                            <div class="h-2 w-full rounded-full bg-[var(--surface-muted-pill)] overflow-hidden"
                                 role="progressbar"
                                 aria-valuenow="{{ $progressPercent }}"
                                 aria-valuemin="0"
                                 aria-valuemax="100"
                                 aria-label="Repair progress: {{ $progressPercent }}%">
                                <div class="h-full rounded-full transition-all duration-300 {{ $progressFillClass }}" style="width: {{ $progressPercent }}%"></div>
                            </div>

                            <p class="hint text-sm m-0 leading-relaxed">{{ $statusSub }}</p>

                            @if($ticket->updated_at)
                                <p class="hint text-xs sm:text-[13px] m-0 flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-[#22C55E] shrink-0" aria-hidden="true"></span>
                                    <span>Updated {{ $ticket->updated_at->diffForHumans() }}</span>
                                </p>
                            @endif
                        </div>

                        @if($ticket->ticketDevices->count() > 1)
                            <div class="p-4 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] flex flex-col gap-2.5">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[var(--ink-muted)]">
                                        Devices in this repair ({{ $ticket->ticketDevices->count() }})
                                    </span>
                                    <span class="hint text-xs">Individual status per device</span>
                                </div>
                                <div class="divide-y divide-[var(--border-row)]">
                                    @foreach($ticket->ticketDevices as $tDev)
                                        @php $tDevProgress = $tDev->progressPercent(); @endphp
                                        <div class="py-2.5 first:pt-0 last:pb-0 flex flex-col gap-1.5">
                                            <div class="flex items-center justify-between gap-3 flex-wrap">
                                                <div class="min-w-0">
                                                    <div class="font-semibold text-sm">{{ $tDev->device?->brand_model ?? 'Device' }}</div>
                                                    <div class="hint text-xs">{{ $tDev->problem_description }}</div>
                                                </div>
                                                <div class="flex items-center gap-2 shrink-0">
                                                    <span class="text-xs font-semibold tabular-nums text-[var(--ink-primary)]">{{ $tDevProgress }}%</span>
                                                    <span class="{{ $tDev->chipClass() }}">{{ $tDev->status }}</span>
                                                </div>
                                            </div>
                                            <div class="h-1.5 w-full rounded-full bg-[var(--surface-muted-pill)] overflow-hidden"
                                                 role="progressbar"
                                                 aria-valuenow="{{ $tDevProgress }}"
                                                 aria-valuemin="0"
                                                 aria-valuemax="100"
                                                 aria-label="{{ $tDev->device?->brand_model ?? 'Device' }} progress: {{ $tDevProgress }}%">
                                                <div class="h-full rounded-full bg-[var(--accent-amber)]" style="width: {{ $tDevProgress }}%"></div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div>
                            <p class="hint m-0 text-sm">Reported issue</p>
                            <p class="m-0 mt-1 wrap-anywhere">{{ $ticket->problem_description }}</p>
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 m-0">
                            <div><dt class="hint">Payment</dt><dd class="m-0 font-semibold">{{ $isPaid ? 'Paid' : ($finalAmount !== null ? 'Due at pickup' : 'No payment due yet') }}</dd></div>
                            <div><dt class="hint">Estimate</dt><dd class="m-0 font-semibold">{{ $quotationAmount !== null ? '₱'.number_format((float) $quotationAmount, 2) : 'Pending diagnosis' }}</dd></div>
                            @if($finalAmount !== null)
                                <div><dt class="hint">{{ $isPaid ? 'Total paid' : 'Balance due' }}</dt><dd class="m-0 font-semibold">₱{{ number_format((float) $finalAmount, 2) }}</dd></div>
                            @endif
                        </dl>

                        <section class="border-t border-[var(--border-row)] pt-4" aria-labelledby="device-timeline-heading">
                            <h3 class="hd text-base m-0" id="device-timeline-heading">Repair timeline</h3>
                            <ol class="list-none m-0 p-0 divide-y divide-[var(--border-row)]">
                                @foreach($timeline as $event)
                                    <li class="py-2 flex flex-wrap justify-between gap-x-4 text-sm">
                                        <span>{{ $event['label'] }}</span>
                                        <time class="hint" datetime="{{ $event['date']->toAtomString() }}">{{ $event['date']->format('M j, Y g:i a') }}</time>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    </section>

                    {{-- MINIMALIST UNDERLINED 3-TAB BAR --}}
                    <div role="tablist" aria-label="Repair details" class="portal-tabs">
                        @php $portalTabKeys = ['progress', 'photos', 'messages']; @endphp
                        @foreach([['progress', 'Quote & plan'], ['photos', 'Photos'], ['messages', 'Messages ('.$ticket->messages->count().')']] as $tIdx => [$tKey, $tLabel])
                            @php
                                $prevTabKey = $portalTabKeys[($tIdx + 2) % 3];
                                $nextTabKey = $portalTabKeys[($tIdx + 1) % 3];
                            @endphp
                            <button type="button"
                                    role="tab"
                                    id="portal-tab-{{ $tKey }}"
                                    aria-controls="portal-panel-{{ $tKey }}"
                                    :aria-selected="(activeTab === '{{ $tKey }}').toString()"
                                    :tabindex="activeTab === '{{ $tKey }}' ? 0 : -1"
                                    class="portal-tab"
                                    @click="activeTab = '{{ $tKey }}'"
                                    @keydown.arrow-right.prevent="activeTab = '{{ $nextTabKey }}'; $nextTick(() => document.getElementById('portal-tab-{{ $nextTabKey }}')?.focus())"
                                    @keydown.arrow-left.prevent="activeTab = '{{ $prevTabKey }}'; $nextTick(() => document.getElementById('portal-tab-{{ $prevTabKey }}')?.focus())">
                                {{ $tLabel }}
                            </button>
                        @endforeach
                    </div>

                    {{-- TAB 1: DIAGNOSIS & REPAIR PLAN / QUOTE --}}
                    <div role="tabpanel" id="portal-panel-progress" aria-labelledby="portal-tab-progress" x-show="activeTab === 'progress'" class="flex flex-col gap-4">
                        <section class="panel p-5 sm:p-6 flex flex-col gap-4" aria-label="Diagnosis and repair plan">
                            <div>
                                <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[var(--ink-muted)] block">
                                    {{ $ticket->hasApprovedQuotation() ? 'Your approved quote' : 'Diagnosis & quote' }}
                                </span>
                                <h2 class="hd text-xl leading-tight mt-1 mb-0">Diagnosis &amp; repair plan</h2>
                                <p class="hint text-sm mt-1.5 mb-0">{{ $explanation }}</p>
                            </div>

                            @if($displayQuote)
                                @if($displayQuote->revision_reason)
                                    <div class="p-3 rounded-lg bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] text-xs">
                                        <strong>Revision reason (v{{ $displayQuote->version }}):</strong> {{ $displayQuote->revision_reason }}
                                    </div>
                                @endif

                                @if($displayQuote->identified_problem || $displayQuote->recommended_repair)
                                    <div class="p-3.5 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] flex flex-col gap-1.5 text-sm">
                                        @if($displayQuote->identified_problem)
                                            <div><span class="hint">Identified issue:</span> {{ $displayQuote->identified_problem }}</div>
                                        @endif
                                        @if($displayQuote->recommended_repair)
                                            <div><span class="hint">Proposed repair:</span> {{ $displayQuote->recommended_repair }}</div>
                                        @endif
                                    </div>
                                @endif

                                <div class="divide-y divide-[var(--border-row)] border-t border-[var(--border-row)] text-sm">
                                    <div class="py-3 flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-medium">{{ $displayQuote->parts_summary ?: 'Replacement parts' }}</span>
                                            <span class="text-[10px] font-semibold uppercase tracking-[0.06em] px-2 py-0.5 rounded bg-[var(--surface-muted-pill)] text-[var(--ink-muted)]">Part</span>
                                        </div>
                                        <span class="font-semibold tabular-nums shrink-0">₱{{ number_format((float) $displayQuote->parts_cost, 2) }}</span>
                                    </div>

                                    <div class="py-3 flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-medium">Repair labor</span>
                                            <span class="text-[10px] font-semibold uppercase tracking-[0.06em] px-2 py-0.5 rounded bg-[var(--surface-muted-pill)] text-[var(--ink-muted)]">Service</span>
                                        </div>
                                        <span class="font-semibold tabular-nums shrink-0">₱{{ number_format((float) $displayQuote->labor_cost, 2) }}</span>
                                    </div>

                                    @if((float) $displayQuote->service_fee > 0)
                                        <div class="py-3 flex items-center justify-between gap-3">
                                            <span class="font-medium">Service fee</span>
                                            <span class="font-semibold tabular-nums shrink-0">₱{{ number_format((float) $displayQuote->service_fee, 2) }}</span>
                                        </div>
                                    @endif

                                    @if((float) $displayQuote->discount > 0)
                                        <div class="py-3 flex items-center justify-between gap-3 text-[var(--status-success-fg)]">
                                            <span class="font-medium">Discount</span>
                                            <span class="font-semibold tabular-nums shrink-0">−₱{{ number_format((float) $displayQuote->discount, 2) }}</span>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            <div class="flex justify-between items-baseline pt-3.5 border-t-2 border-[var(--ink-primary)]">
                                <div>
                                    <span class="hd text-base uppercase tracking-[0.04em] block">Total</span>
                                    <span class="hint text-xs">
                                        {{ $ticket->quotation_status }}
                                        @if($ticket->approved_quotation_version)
                                            (v{{ $ticket->approved_quotation_version }})
                                        @endif
                                    </span>
                                </div>
                                <span class="hd text-2xl tabular-nums">
                                    {{ $quotationAmount !== null ? '₱'.number_format((float) $quotationAmount, 2) : 'Pending diagnosis' }}
                                </span>
                            </div>

                            @if($pendingQuote)
                                <form x-ref="decisionForm"
                                      action="{{ route('portal.quotations.decision', $pendingQuote) }}"
                                      method="POST"
                                      class="p-4 rounded-lg bg-[var(--status-warn-bg)] border border-[var(--accent-amber)]/35 flex flex-col gap-3">
                                    @csrf
                                    <input type="hidden" name="ref" value="{{ $ticket->trackingReference() }}">
                                    @if($order)<input type="hidden" name="device" value="{{ $ticket->id }}">@endif
                                    <input type="hidden" name="decision" x-ref="decisionInput" value="">

                                    <div class="text-sm font-semibold text-[var(--ink-primary)]">
                                        Estimate v{{ $pendingQuote->version }} is awaiting your decision (<span class="tabular-nums">₱{{ number_format((float) $pendingQuote->estimated_total, 2) }}</span>).
                                    </div>
                                    <div class="fld">
                                        <label for="portal-decision-notes" class="text-xs">Notes (optional)</label>
                                        <input id="portal-decision-notes" type="text" name="decision_notes" class="input-box bg-[var(--surface-panel)]" placeholder="Optional note for the shop">
                                    </div>
                                    <div class="flex flex-wrap gap-2.5">
                                        <button type="button" class="btn btn-p" @click="confirmDecision = 'Approved'">
                                            Approve Estimate
                                        </button>
                                        <button type="button" class="btn btn-q text-[var(--status-danger-fg)]" @click="confirmDecision = 'Declined'">
                                            Decline Estimate
                                        </button>
                                    </div>
                                </form>
                            @endif
                        </section>
                    </div>

            {{-- TAB 2: PHOTOS --}}
            <div role="tabpanel" id="portal-panel-photos" aria-labelledby="portal-tab-photos" x-show="activeTab === 'photos'" x-cloak>
                <section class="panel p-5 sm:p-6 flex flex-col gap-3" aria-label="Photo proof">
                    <div>
                        <h2 class="hd text-lg leading-tight m-0">Photos of your device</h2>
                        <p class="hint text-sm mt-1 mb-0">Our technician photographs your device before, during, and after the repair. Select an uploaded photo to enlarge it.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach($photoCards as $pc)
                            @php
                                $uploaded = $photosByStage->get($pc['stage']);
                                $uploadedUrl = $uploaded ? $uploaded->url : '';
                                $cardNote = $uploaded
                                    ? ($uploaded->caption ?: 'Uploaded by technician')
                                    : 'Pending technician photo';
                            @endphp
                            @if($uploaded)
                                <button type="button"
                                        class="flex flex-col gap-1.5 text-left border border-[var(--border-panel)] rounded-lg p-2.5 bg-[var(--surface-subtle)] cursor-pointer hover:border-[var(--accent-amber-deep)] transition-colors"
                                        aria-label="Enlarge photo: {{ $pc['label'] }}"
                                        @click="lightbox = @js([
                                            'label' => $pc['label'],
                                            'note' => $cardNote,
                                            'url' => $uploadedUrl,
                                        ])">
                                    <img src="{{ $uploadedUrl }}" alt="{{ $pc['label'] }}" class="w-full h-[140px] object-cover rounded">
                                    <span class="font-semibold text-sm text-[var(--ink-primary)]">{{ $pc['label'] }}</span>
                                    <span class="hint text-xs">{{ $cardNote }}</span>
                                </button>
                            @else
                                <div class="flex flex-col gap-1.5 text-left border border-dashed border-[var(--border-control)] rounded-lg p-2.5 bg-[var(--surface-subtle)]">
                                    <div class="w-full h-[140px] rounded bg-[var(--surface-muted-pill)] flex items-center justify-center text-xs hint text-center px-3">
                                        Not uploaded yet
                                    </div>
                                    <span class="font-semibold text-sm text-[var(--ink-primary)]">{{ $pc['label'] }}</span>
                                    <span class="hint text-xs">{{ $cardNote }}</span>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </section>
            </div>

            {{-- TAB 3: MESSAGES --}}
            <div role="tabpanel" id="portal-panel-messages" aria-labelledby="portal-tab-messages" x-show="activeTab === 'messages'" x-cloak>
                <section class="panel p-5 sm:p-6 flex flex-col gap-4" aria-label="Messages with the shop">
                    <div>
                        <h2 class="hd text-lg leading-tight m-0">Messages with the shop</h2>
                        <p class="hint text-sm mt-1 mb-0">Staff reply here, and we also email you when updates arrive.</p>
                    </div>

                    <div class="flex flex-col gap-3 max-h-[360px] overflow-y-auto py-1 px-0.5" role="log" aria-live="polite" tabindex="0">
                        @forelse($ticket->messages as $msg)
                            @php $isCustomer = $msg->sender_type === 'customer'; @endphp
                            <div class="flex flex-col gap-1 max-w-[88%] {{ $isCustomer ? 'self-end items-end' : 'self-start items-start' }}">
                                <div class="flex items-center gap-2 hint text-xs">
                                    <span class="font-medium">{{ $isCustomer ? 'You' : $msg->sender_name }}</span>
                                    <span class="tabular-nums">{{ $msg->created_at?->format('M j, g:i a') }}</span>
                                </div>
                                <div class="px-4 py-2.5 rounded-xl text-sm leading-relaxed whitespace-pre-wrap {{ $isCustomer ? 'bg-[var(--status-warn-bg)] text-[var(--ink-primary)] border border-[var(--accent-amber)]/30 rounded-br-sm' : 'bg-[#111] text-white border border-[#353028] rounded-bl-sm' }}">
                                    @if($msg->rating)
                                        <div class="flex items-center gap-0.5 mb-1 text-[var(--link-amber)]" aria-label="Rated {{ $msg->rating }} out of 5 stars">
                                            @for($star = 1; $star <= 5; $star++)
                                                <span class="text-sm leading-none" aria-hidden="true">{{ $star <= $msg->rating ? '★' : '☆' }}</span>
                                            @endfor
                                            <span class="ml-1.5 text-[11px] font-bold tabular-nums">{{ $msg->rating }}/5</span>
                                        </div>
                                    @endif
                                    <div>{{ $msg->body }}</div>
                                </div>
                                @if($msg->attachmentUrl())
                                    <button type="button"
                                            class="mt-1 p-0 border-0 bg-transparent cursor-pointer rounded-lg overflow-clip"
                                            aria-label="Enlarge attached photo"
                                            @click="lightbox = @js([
                                                'label' => 'Message photo',
                                                'note' => ($isCustomer ? 'Sent by you' : $msg->sender_name),
                                                'url' => $msg->attachmentUrl(),
                                            ])">
                                        <img src="{{ $msg->attachmentUrl() }}" alt="Photo attached to message" class="max-w-[200px] max-h-[160px] object-cover rounded-lg border border-[var(--border-panel)]">
                                    </button>
                                @endif
                            </div>
                        @empty
                            <div class="flex flex-col gap-1 max-w-[88%] self-start">
                                <div class="flex items-center gap-2 hint text-xs">
                                    <span class="font-medium">iRepair Team</span>
                                    <span>Today</span>
                                </div>
                                <div class="px-4 py-2.5 rounded-xl rounded-bl-sm bg-[#111] text-white border border-[#353028] text-sm">
                                    Hi {{ $firstName }}, you can write to us here anytime about your repair.
                                </div>
                            </div>
                        @endforelse
                    </div>

                    <div class="flex gap-2 overflow-x-auto pb-1">
                        @foreach(['When will it be ready?', 'Can you call me?', 'I want to change my pickup date.'] as $quickText)
                            <button type="button"
                                    class="inline-flex items-center min-h-[44px] px-3.5 border border-[var(--border-control)] rounded-full bg-[var(--surface-panel)] font-semibold text-[13px] cursor-pointer text-[var(--ink-primary)] shrink-0 hover:bg-[var(--surface-hover)] transition-colors"
                                    @click="draft = @js($quickText); $nextTick(() => document.getElementById('msg')?.focus())">
                                {{ $quickText }}
                            </button>
                        @endforeach
                    </div>

                    <form action="{{ route('portal.messages.store') }}" method="POST" enctype="multipart/form-data" class="pt-3.5 border-t border-[var(--border-row)] flex flex-col gap-3.5">
                        @csrf
                        <input type="hidden" name="ref" value="{{ $ticket->trackingReference() }}">
                                    @if($order)<input type="hidden" name="device" value="{{ $ticket->id }}">@endif

                        <div>
                            <label for="msg" class="font-semibold text-[13px] block mb-1">Write a message</label>
                            <textarea class="input-box min-h-[76px]"
                                      id="msg"
                                      name="body"
                                      enterkeyhint="send"
                                      aria-describedby="msg-enter-hint"
                                      @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); if (!$event.isComposing && $event.keyCode !== 229) $event.target.form?.requestSubmit(); }"
                                      placeholder="Type your message to the shop"
                                      x-model="draft"></textarea>
                            <p id="msg-enter-hint" class="hint text-xs mt-1 mb-0">Press Enter to send, or Shift+Enter for a new line.</p>
                        </div>

                        @if(session('portal_empty_msg'))
                            <div role="alert" class="px-3.5 py-2.5 rounded-lg bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] font-semibold text-sm">
                                Write a message or attach a photo before sending.
                            </div>
                        @endif

                        @if(session('portal_sent'))
                            <div role="status" class="px-3.5 py-2.5 rounded-lg bg-[var(--status-success-bg)] text-[var(--status-success-fg)] font-semibold text-sm">
                                Message sent. The shop will reply here during opening hours.
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3 flex-wrap">
                                <input id="att" name="attachment" type="file" accept="image/*" @change="handleAttachment($event)" class="sr-only peer" x-ref="attInput">
                                <label for="att"
                                       class="btn btn-q text-xs cursor-pointer peer-focus-visible:outline-[3px] peer-focus-visible:outline-[var(--accent-amber-deep)] peer-focus-visible:outline-offset-2">
                                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="m21 15-5-5L5 19"/></svg>
                                    <span x-text="attachPreview ? 'Change photo' : 'Attach photo'"></span>
                                </label>
                                <div x-show="attachPreview" x-cloak class="flex items-center gap-2">
                                    <img :src="attachPreview" alt="Photo you are attaching" class="w-10 h-10 object-cover rounded border border-[var(--border-panel)]">
                                    <button type="button"
                                            @click="attachPreview = ''; $refs.attInput.value = ''"
                                            class="text-xs text-[var(--status-danger-fg)] hover:bg-[var(--status-danger-bg)] font-semibold px-2.5 min-h-[36px] rounded cursor-pointer bg-transparent border-0">
                                        Remove
                                    </button>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-p px-6 h-11 text-sm">Send message</button>
                        </div>
                    </form>
                </section>
            </div>

                    {{-- DEDICATED CUSTOMER REVIEW SECTION (ELIGIBLE ONLY WHEN DEVICE IS RELEASED) --}}
                    @if($isEligibleForReview)
                        <section id="customer-review-section" class="panel p-5 sm:p-6 flex flex-col gap-4 border-t-4 border-t-[var(--accent-amber)]" aria-labelledby="customer-review-heading">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[var(--ink-muted)] block">Verified Customer Feedback</span>
                                    <h2 id="customer-review-heading" class="hd text-xl leading-tight mt-1 mb-0">Rate Your Repair Experience</h2>
                                    <p class="hint text-sm mt-1.5 mb-0">Your feedback helps us improve our repair services and helps other customers make informed decisions.</p>
                                </div>
                            </div>

                            @if($submittedReview && ! $errors->any())
                                <div x-show="!reviewEditing" class="p-4 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] flex flex-col gap-3">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <div class="flex items-center gap-1.5 text-[var(--link-amber)]" aria-label="Rated {{ $submittedReview->rating }} out of 5 stars">
                                            @for($star = 1; $star <= 5; $star++)
                                                <span class="text-base leading-none" aria-hidden="true">{{ $star <= $submittedReview->rating ? '★' : '☆' }}</span>
                                            @endfor
                                            <span class="ml-1 text-xs font-bold text-[var(--ink-primary)] tabular-nums">{{ $submittedReview->rating }}/5 — {{ $submittedReview->ratingLabel() }}</span>
                                        </div>
                                        <span class="hint text-xs tabular-nums">Submitted {{ $submittedReview->created_at?->format('M j, Y') }}</span>
                                    </div>

                                    @if($submittedReview->feedback)
                                        <p class="m-0 text-sm text-[var(--ink-primary)] leading-relaxed whitespace-pre-line">“{{ $submittedReview->feedback }}”</p>
                                    @endif

                                    @if($submittedReview->images->isNotEmpty())
                                        <div class="flex items-center gap-2.5 flex-wrap">
                                            @foreach($submittedReview->images as $rImg)
                                                <button type="button"
                                                        class="p-0 border border-[var(--border-panel)] rounded-lg overflow-hidden bg-[var(--surface-panel)] cursor-pointer hover:border-[var(--accent-amber-deep)]"
                                                        aria-label="Enlarge uploaded review photo"
                                                        @click="lightbox = @js([
                                                            'label' => 'Your repair review photo',
                                                            'note' => $submittedReview->repairServiceLabel(),
                                                            'url' => $rImg->url($ticket->trackingReference()),
                                                        ])">
                                                    <img src="{{ $rImg->url($ticket->trackingReference()) }}" alt="Uploaded repair review photo" class="w-20 h-20 object-cover block" loading="lazy">
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="flex items-center justify-between gap-2 flex-wrap pt-2 border-t border-[var(--border-row)] text-xs">
                                        <span class="hint">
                                            {{ $submittedReview->publication_consent ? 'Displayed publicly on iRepairLink.' : 'Internal feedback only (not displayed publicly).' }}
                                        </span>
                                        <button type="button" class="btn btn-q h-9 px-3.5 text-xs" @click="reviewEditing = true">
                                            Edit Review
                                        </button>
                                    </div>
                                </div>
                            @endif

                            <form x-show="{{ $submittedReview ? 'reviewEditing' : 'true' }}"
                                  @if($submittedReview && ! $errors->any()) x-cloak @endif
                                  action="{{ $submittedReview ? route('portal.reviews.update', $submittedReview) : route('portal.reviews.store') }}"
                                  method="POST"
                                  enctype="multipart/form-data"
                                  @submit="if (reviewSubmitting) { $event.preventDefault(); return; } reviewSubmitting = true;"
                                  class="flex flex-col gap-4">
                                @csrf
                                @if($submittedReview)
                                    @method('PATCH')
                                @endif
                                <input type="hidden" name="ref" value="{{ $ticket->trackingReference() }}">
                                    @if($order)<input type="hidden" name="device" value="{{ $ticket->id }}">@endif

                                {{-- Overall rating --}}
                                <div class="flex flex-col gap-2">
                                    <span class="font-semibold text-[13px] text-[var(--ink-primary)]">
                                        Overall rating <span class="text-[var(--status-danger-fg)]" aria-hidden="true">*</span>
                                    </span>
                                    <input type="hidden" name="rating" :value="reviewRating > 0 ? reviewRating : ''">
                                    <div class="flex items-center gap-3 flex-wrap">
                                        <div class="flex items-center gap-1" role="radiogroup" aria-label="Overall rating">
                                            @for($star = 1; $star <= 5; $star++)
                                                <button type="button"
                                                        role="radio"
                                                        data-review-star="{{ $star }}"
                                                        :aria-checked="(reviewRating === {{ $star }}).toString()"
                                                        :tabindex="(reviewRating === {{ $star }} || (reviewRating === 0 && {{ $star }} === 1)) ? 0 : -1"
                                                        aria-label="{{ \App\Models\CustomerReview::RATING_LABELS[$star] ?? $star.' stars' }}"
                                                        @mouseenter="reviewHoverRating = {{ $star }}"
                                                        @mouseleave="reviewHoverRating = 0"
                                                        @click="setReviewRating({{ $star }})"
                                                        @keydown.arrow-right.prevent="setReviewRating({{ $star }} < 5 ? {{ $star + 1 }} : 1, true)"
                                                        @keydown.arrow-up.prevent="setReviewRating({{ $star }} < 5 ? {{ $star + 1 }} : 1, true)"
                                                        @keydown.arrow-left.prevent="setReviewRating({{ $star }} > 1 ? {{ $star - 1 }} : 5, true)"
                                                        @keydown.arrow-down.prevent="setReviewRating({{ $star }} > 1 ? {{ $star - 1 }} : 5, true)"
                                                        @keydown.home.prevent="setReviewRating(1, true)"
                                                        @keydown.end.prevent="setReviewRating(5, true)"
                                                        class="w-11 h-11 rounded-lg border border-transparent hover:bg-[var(--surface-hover)] inline-flex items-center justify-center cursor-pointer transition-colors bg-transparent p-0">
                                                    <svg class="w-7 h-7 transition-colors"
                                                         :class="(reviewHoverRating || reviewRating) >= {{ $star }} ? 'text-[var(--accent-amber)] fill-[var(--accent-amber)]' : 'text-[var(--border-input)] fill-none'"
                                                         viewBox="0 0 24 24"
                                                         stroke="currentColor"
                                                         stroke-width="1.8"
                                                         aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z"/>
                                                    </svg>
                                                </button>
                                            @endfor
                                        </div>
                                        <span class="text-xs font-semibold text-[var(--status-warn-fg)]"
                                              x-text="ratingDescriptions[reviewHoverRating || reviewRating] || 'Select a star rating (1 to 5)'"></span>
                                    </div>
                                    @error('rating')
                                        <p class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- Customer feedback --}}
                                <div class="fld">
                                    <div class="flex items-center justify-between gap-2">
                                        <label for="review-feedback">Customer feedback (optional)</label>
                                        <span class="hint text-xs tabular-nums" x-text="(reviewFeedback ? reviewFeedback.length : 0) + ' / 1,000'"></span>
                                    </div>
                                    <textarea id="review-feedback"
                                              name="feedback"
                                              rows="3"
                                              maxlength="1000"
                                              x-model="reviewFeedback"
                                              class="input-box"
                                              @error('feedback') aria-invalid="true" aria-describedby="review-feedback-err" @enderror
                                              placeholder="Tell us about your device repair, turnaround time, and counter experience"></textarea>
                                    @error('feedback')
                                        <p id="review-feedback-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- Repair photographs (up to 3) --}}
                                <div class="flex flex-col gap-2">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <span class="font-semibold text-[13px] text-[var(--ink-primary)]">Repair photographs (optional, up to 3)</span>
                                        <span class="hint text-xs">JPG, JPEG, PNG, or WebP · Max 5 MB each</span>
                                    </div>

                                    @if($submittedReview && $submittedReview->images->isNotEmpty())
                                        <div class="flex items-center gap-2.5 flex-wrap">
                                            @foreach($submittedReview->images as $existingImg)
                                                <div class="relative p-1 border border-[var(--border-panel)] rounded-lg bg-[var(--surface-subtle)]"
                                                     :class="removedExistingIds.includes({{ $existingImg->id }}) ? 'opacity-45' : ''">
                                                    <img src="{{ $existingImg->url($ticket->trackingReference()) }}" alt="Previously uploaded photo" class="w-20 h-20 object-cover rounded block">
                                                    <button type="button"
                                                            @click="toggleRemoveExistingPhoto({{ $existingImg->id }})"
                                                            class="mt-1 w-full text-[11px] font-semibold px-2 py-1 rounded border-0 cursor-pointer bg-transparent text-[var(--status-danger-fg)] hover:bg-[var(--status-danger-bg)]"
                                                            x-text="removedExistingIds.includes({{ $existingImg->id }}) ? 'Undo remove' : 'Remove'"></button>
                                                    <template x-if="removedExistingIds.includes({{ $existingImg->id }})">
                                                        <input type="hidden" name="remove_image_ids[]" value="{{ $existingImg->id }}">
                                                    </template>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="flex items-center gap-3 flex-wrap">
                                        <input id="review-photos-input"
                                               x-ref="reviewPhotoInput"
                                               name="photos[]"
                                               type="file"
                                               multiple
                                               accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                                               @change="handleReviewPhotos($event, {{ $submittedReview ? $submittedReview->images->count() : 0 }})"
                                               class="sr-only peer">
                                        <label for="review-photos-input"
                                               class="btn btn-q text-xs cursor-pointer peer-focus-visible:outline-[3px] peer-focus-visible:outline-[var(--accent-amber-deep)] peer-focus-visible:outline-offset-2">
                                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="m21 15-5-5L5 19"/></svg>
                                            <span>Add photographs</span>
                                        </label>
                                    </div>

                                    <div x-show="reviewSelectedFiles.length > 0" x-cloak class="flex items-center gap-2.5 flex-wrap">
                                        <template x-for="(item, idx) in reviewSelectedFiles" :key="idx">
                                            <div class="p-1 border border-[var(--border-panel)] rounded-lg bg-[var(--surface-subtle)] flex flex-col items-center gap-1">
                                                <img :src="item.preview" :alt="item.name" class="w-20 h-20 object-cover rounded block">
                                                <button type="button"
                                                        @click="removeReviewPhoto(idx)"
                                                        class="w-full text-[11px] font-semibold px-2 py-0.5 rounded border-0 cursor-pointer bg-transparent text-[var(--status-danger-fg)] hover:bg-[var(--status-danger-bg)]">
                                                    Remove
                                                </button>
                                            </div>
                                        </template>
                                    </div>

                                    <p x-show="reviewPhotoError" x-cloak x-text="reviewPhotoError" role="alert" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold"></p>
                                    @error('photos')
                                        <p class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                                    @enderror
                                    @error('photos.*')
                                        <p class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- Publication consent --}}
                                <label class="flex items-start gap-2.5 p-3.5 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] cursor-pointer text-xs leading-relaxed">
                                    <input type="checkbox"
                                           name="publication_consent"
                                           value="1"
                                           x-model="reviewConsent"
                                           class="mt-0.5 w-4 h-4 shrink-0">
                                    <span>
                                        <strong class="block text-[var(--ink-primary)] font-semibold">Allow public display on iRepairLink</strong>
                                        <span class="hint">By checking this box, I allow iRepair Gadget Service Center to display my rating, written feedback, display name ({{ $firstName }}), and uploaded photographs publicly on the landing page. Uncheck to keep feedback internal only.</span>
                                    </span>
                                </label>

                                <div class="flex items-center justify-end gap-2.5 pt-1">
                                    @if($submittedReview)
                                        <button type="button" class="btn btn-q text-xs" @click="reviewEditing = false">Cancel</button>
                                    @endif
                                    <button type="submit"
                                            class="btn btn-p px-6 h-11 text-sm"
                                            :disabled="reviewSubmitting || reviewRating < 1">
                                        <span x-text="reviewSubmitting ? 'Submitting...' : '{{ $submittedReview ? 'Update Review' : 'Submit Review' }}'"></span>
                                    </button>
                                </div>
                            </form>
                        </section>
                    @elseif($ticket->isReadyForPickup())
                        <section class="panel p-4 flex items-center justify-between gap-3 flex-wrap" aria-label="Customer review status">
                            <div>
                                <span class="font-semibold text-sm block text-[var(--ink-primary)]">Customer review unlocks after pickup</span>
                                <span class="hint text-xs">Once your repaired device is handed over and marked Released, you can submit a verified review and repair photos here.</span>
                            </div>
                        </section>
                    @endif
                </div>

                {{-- RIGHT COLUMN: VISIT US, STAY UPDATED & DETAILS --}}
                <aside class="lg:col-span-4 flex flex-col gap-5 min-w-0" aria-label="Shop location and updates">
                    {{-- VISIT US CARD --}}
                    <section class="panel p-5 flex flex-col gap-3.5" aria-labelledby="visit-us-heading">
                        <div>
                            <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[var(--ink-muted)] block">Visit us</span>
                            <h2 id="visit-us-heading" class="hd text-base mt-1 mb-0">{{ $shopSettings['shop_name'] ?? 'iRepair Gadget Service Center' }}</h2>
                            <p class="hint text-xs mt-1 mb-0">{{ $shopSettings['shop_address'] ?? '2nd Floor, Padama Building, RH7 Sinsuat Ave, Cotabato City' }}</p>
                        </div>

                        <div class="h-[168px] rounded-lg overflow-clip border border-[var(--border-panel)] bg-[var(--surface-muted-pill)]">
                            <iframe
                                title="Map of {{ $shopSettings['shop_name'] ?? 'iRepair Gadget Service Center' }}"
                                src="https://maps.google.com/maps?q=iRepair+gadgets+service+center&amp;ll=7.2034593,124.2407189&amp;z=17&amp;t=m&amp;output=embed"
                                class="w-full h-full border-0 block"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade"
                                allowfullscreen></iframe>
                        </div>

                        <p class="hint text-xs m-0">Hours · <strong class="font-semibold text-[var(--ink-primary)]">{{ $shopSettings['business_hours'] ?? '10:00 AM–6:00 PM' }}</strong></p>

                        <div class="flex items-center gap-2">
                            <a href="https://maps.app.goo.gl/PSLCLeA8pGYD4mFk6"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="btn btn-p w-full justify-center text-xs sm:text-sm">
                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                <span>Get directions</span>
                                <span class="visually-hidden"> (opens in new tab)</span>
                            </a>
                        </div>
                    </section>

                    {{-- STAY UPDATED CARD --}}
                    <section class="panel p-5 flex flex-col gap-3" aria-labelledby="stay-updated-heading">
                        <div>
                            <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[var(--ink-muted)] block">Stay updated</span>
                            <h2 id="stay-updated-heading" class="sr-only">Email notifications</h2>
                            <p class="hint text-xs mt-1 mb-0">We’ll email you as your repair moves.</p>
                        </div>

                        <div class="flex items-center justify-between gap-3 pt-2.5 border-t border-[var(--border-row)]">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-9 h-9 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] inline-flex items-center justify-center text-[var(--link-amber)] shrink-0" aria-hidden="true">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <span class="font-semibold text-sm block">Email updates</span>
                                    <span class="hint text-xs block truncate">
                                        {{ $ticket->customer?->email ? 'Repair updates sent via email' : 'Add your email at the counter' }}
                                    </span>
                                </div>
                            </div>
                            @if($ticket->customer?->email)
                                <span class="w-6 h-6 rounded-full bg-[var(--status-success-bg)] text-[var(--status-success-fg)] inline-flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 10.5l3.5 3.5 7.5-8"/></svg>
                                    <span class="sr-only">Email notifications active</span>
                                </span>
                            @endif
                        </div>

                        @if($isEligibleForReview)
                            <div class="pt-3 border-t border-[var(--border-row)] flex items-center justify-between gap-2">
                                @if($submittedReview)
                                    <span class="text-xs font-semibold text-[var(--ink-primary)]">Your review</span>
                                    <button type="button"
                                            @click="openReviewSection()"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-[var(--status-warn-bg)] border border-[var(--accent-amber)]/35 text-[var(--status-warn-fg)] text-xs font-bold tabular-nums cursor-pointer">
                                        <span aria-hidden="true">★</span> {{ $submittedReview->rating }}/5 Rated
                                    </button>
                                @else
                                    <span class="hint text-xs">Device released?</span>
                                    <button type="button"
                                            @click="openReviewSection()"
                                            class="inline-flex items-center gap-1 min-h-[36px] px-3 rounded-full bg-[var(--status-warn-bg)] hover:bg-[var(--surface-hover)] border border-[var(--accent-amber)]/40 text-[var(--link-amber)] text-xs font-bold cursor-pointer transition-colors">
                                        <span aria-hidden="true">★</span> Rate your repair
                                    </button>
                                @endif
                            </div>
                        @endif
                    </section>

                    {{-- REPAIR DETAILS CARD --}}
                    <section class="panel p-5 flex flex-col gap-2.5" aria-labelledby="repair-details-heading">
                        <h2 id="repair-details-heading" class="m-0 text-[11px] font-semibold uppercase tracking-[0.08em] text-[var(--ink-muted)]">Repair details</h2>
                        <dl class="m-0 flex flex-col gap-2 text-xs sm:text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="hint">Technician</dt>
                                <dd class="m-0 font-semibold text-right">{{ $ticket->technician?->name ?? ($ticket->diagnosedBy?->name ?? 'Shop Bench') }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="hint">Estimated completion</dt>
                                <dd class="m-0 font-semibold text-right">{{ $ticket->formattedDue() }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-2 border-t border-[var(--border-row)]">
                                <dt class="hint">Payment</dt>
                                <dd class="m-0 text-right hint">Cash, GCash, or bank transfer on pickup</dd>
                            </div>
                        </dl>
                    </section>
                </aside>
            </div>
        @endif
    </main>

    {{-- QUOTATION DECISION CONFIRMATION DIALOG --}}
    @if($ticket && ($pendingQuote ?? null))
        <dialog x-modal="confirmDecision !== null"
                @close="confirmDecision = null"
                closedby="any"
                aria-labelledby="decision-dialog-title"
                class="shop-dialog shop-dialog--narrow">
            <div class="p-6 flex flex-col gap-4">
                <h2 id="decision-dialog-title"
                    class="hd text-lg m-0"
                    x-text="confirmDecision === 'Approved' ? 'Approve repair estimate?' : 'Decline repair estimate?'">
                </h2>
                <p class="hint text-sm m-0"
                   x-text="confirmDecision === 'Approved'
                       ? 'You are approving Estimate v{{ $pendingQuote->version }} for ₱{{ number_format((float) $pendingQuote->estimated_total, 2) }}. Our technician will proceed with the repair.'
                       : 'You are declining Estimate v{{ $pendingQuote->version }}. No repair work will be charged, and you can pick up your device at the counter.'">
                </p>
                <div class="flex justify-end gap-2.5 pt-2">
                    <button type="button" class="btn btn-q" @click="confirmDecision = null">Cancel</button>
                    <button type="button"
                            class="btn"
                            :class="confirmDecision === 'Approved' ? 'btn-p' : 'btn-q text-[var(--status-danger-fg)]'"
                            @click="submitConfirmedDecision()"
                            x-text="confirmDecision === 'Approved' ? 'Confirm approval' : 'Confirm decline'">
                    </button>
                </div>
            </div>
        </dialog>
    @endif

    {{-- PHOTO LIGHTBOX DIALOG --}}
    <dialog x-modal="lightbox !== null"
            @close="lightbox = null"
            closedby="any"
            aria-labelledby="portal-lightbox-title"
            class="shop-dialog shop-dialog--narrow">
        <div class="p-5 flex flex-col gap-3 items-center">
            <template x-if="lightbox && lightbox.url">
                <img :src="lightbox.url" :alt="lightbox.label" class="max-h-[70dvh] w-auto max-w-full rounded-lg border border-[var(--border-panel)]">
            </template>
            <h2 id="portal-lightbox-title" class="font-bold text-base m-0 text-center" x-text="lightbox ? lightbox.label : 'Photo preview'"></h2>
            <div class="hint text-center text-sm" x-text="lightbox ? lightbox.note : ''"></div>
            <button type="button" class="btn btn-q w-full" @click="lightbox = null">Close</button>
        </div>
    </dialog>
</div>
</body>
</html>
