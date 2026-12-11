@extends('layouts.staff')
@section('title', 'Settings')
@section('crumb', 'Settings')

@section('content')
<main class="flex-1 w-full min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-12 flex flex-col gap-6"
      x-data="{
          channel: @js($settings['notification_channel'] ?? 'Email'),
          mailer: @js($settings['mail_mailer'] ?? 'log'),
          encryption: @js($settings['mail_encryption'] ?? 'tls'),
          mailFromAddress: @js($settings['mail_from_address'] ?? 'noreply@irepair.com'),
          mailFromName: @js($settings['mail_from_name'] ?? 'iRepair Gadget Service Center'),
          mailHost: @js($settings['mail_host'] ?? 'smtp.gmail.com'),
          mailPort: @js($settings['mail_port'] ?? '587'),
          mailUsername: @js($settings['mail_username'] ?? ''),
          mailPassword: '',
          showPassword: false,
          shopAddresses: @js($shopAddresses ?? ['2nd Floor, Padama Building, RH7 Sinsuat Avenue, Cotabato City']),
          hours: @js(old('business_hours_schedule', $businessHoursSchedule ?? \App\Support\BusinessHours::emptySchedule())),
          clearHours() {
              Object.keys(this.hours).forEach((day) => {
                  this.hours[day] = { closed: false, open: '', close: '' };
              });
          },
          addShopAddress() {
              this.shopAddresses.push('');
          },
          removeShopAddress(idx) {
              if (this.shopAddresses.length > 1) {
                  this.shopAddresses.splice(idx, 1);
              }
          }
      }">
    <header>
        <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12] m-0">Settings</h1>
        <p class="hint text-sm mt-1 mb-0">Manage shop details shown on the public site, repair defaults, and outgoing email delivery.</p>
    </header>

    @if($errors->any())
        <div role="alert" class="px-4 py-3 rounded-lg bg-[#FCE8E6] border border-[#9A2A14] text-[#9A2A14] text-sm font-semibold">
            {{ $errors->first() }}
        </div>
    @endif

    <form action="{{ route('settings.update') }}" method="POST" class="flex flex-col gap-6" autocomplete="off">
        @csrf
        <input type="hidden" name="notification_channel" :value="channel">
        <input type="hidden" name="mail_mailer" :value="mailer">
        <input type="hidden" name="mail_encryption" :value="encryption">

        {{-- SECTION 1: SHOP PROFILE & PUBLIC INFORMATION --}}
        <section class="panel min-w-0 p-6 flex flex-col gap-5">
            <div class="pb-3 border-b border-[var(--border-row)]">
                <h2 class="hd h2 m-0">Shop profile &amp; public information</h2>
                <p class="hint text-xs mt-1 mb-0">Used on the public landing page, map section, footer, receipts, and outgoing emails. Leave optional fields blank to hide them.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div class="fld">
                    <label for="s1">Shop name</label>
                    <input class="input-box" id="s1" name="shop_name" type="text" value="{{ old('shop_name', $settings['shop_name'] ?? 'iRepair Gadget Service Center') }}" required>
                </div>
                <div class="fld">
                    <label for="s2">Branch (optional)</label>
                    <input class="input-box" id="s2" name="branch_name" type="text" value="{{ old('branch_name', $settings['branch_name'] ?? '') }}">
                </div>
                <div class="fld md:col-span-2 xl:col-span-1">
                    <label for="si-tagline">Shop tagline</label>
                    <input class="input-box" id="si-tagline" name="shop_tagline" type="text" maxlength="255" value="{{ old('shop_tagline', $settings['shop_tagline'] ?? '') }}" placeholder="Phone, tablet, and laptop repair, diagnosed first and quoted before work starts.">
                </div>

                <div class="fld">
                    <label for="si-phone-1">Public phone 1</label>
                    <input class="input-box" id="si-phone-1" name="shop_phone_1" type="tel" maxlength="50" value="{{ old('shop_phone_1', $settings['shop_phone_1'] ?? '') }}" placeholder="0976 066 6634">
                </div>
                <div class="fld">
                    <label for="si-phone-2">Public phone 2 (optional)</label>
                    <input class="input-box" id="si-phone-2" name="shop_phone_2" type="tel" maxlength="50" value="{{ old('shop_phone_2', $settings['shop_phone_2'] ?? '') }}" placeholder="0927 838 2900">
                </div>
                <div class="fld">
                    <label for="s3">Internal contact number</label>
                    <input class="input-box" id="s3" name="contact_number" type="tel" autocomplete="tel" value="{{ old('contact_number', $settings['contact_number'] ?? '') }}" placeholder="0917-555-0100">
                </div>

                <div class="fld">
                    <label for="si-email">Public email (optional)</label>
                    <input class="input-box" id="si-email" name="shop_email" type="email" maxlength="255" spellcheck="false" value="{{ old('shop_email', $settings['shop_email'] ?? '') }}" placeholder="Leave blank if not shown publicly">
                </div>
                <div class="fld">
                    <label for="si-landmark">Landmark (optional)</label>
                    <input class="input-box" id="si-landmark" name="shop_landmark" type="text" maxlength="255" value="{{ old('shop_landmark', $settings['shop_landmark'] ?? '') }}" placeholder="e.g. Across from City Hall, 2nd floor">
                </div>
                <div class="fld md:col-span-2 xl:col-span-1">
                    <label for="si-warranty">Public repair warranty note (optional)</label>
                    <input class="input-box" id="si-warranty" name="warranty_text" type="text" maxlength="150" value="{{ old('warranty_text', $settings['warranty_text'] ?? '') }}" placeholder="e.g. 30-day warranty on replaced parts">
                    <span class="hint text-xs">Shown in Why Choose Us and FAQ only when filled (max 150 chars).</span>
                </div>

                <div class="fld md:col-span-2 xl:col-span-3">
                    <label for="si-payments">Accepted payment methods</label>
                    <input class="input-box" id="si-payments" name="payment_methods_text" type="text" maxlength="255" value="{{ old('payment_methods_text', $settings['payment_methods_text'] ?? \App\Models\ShopSetting::DEFAULT_PAYMENT_METHODS) }}" placeholder="Cash, GCash, or bank transfer.">
                    <span class="hint text-xs">Used across the footer, Why Choose Us, and Shop Workflow. Defaults to &ldquo;Cash, GCash, or bank transfer.&rdquo; if left blank.</span>
                </div>

                <div class="md:col-span-2 xl:col-span-3 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="fld">
                        <label for="si-maps-embed">Google Maps embed URL</label>
                        <input class="input-box" id="si-maps-embed" name="maps_embed_url" type="url" maxlength="1000" spellcheck="false" value="{{ old('maps_embed_url', $settings['maps_embed_url'] ?? '') }}" placeholder="https://maps.google.com/maps?...">
                    </div>
                    <div class="fld">
                        <label for="si-maps-dir">Google Maps directions link</label>
                        <input class="input-box" id="si-maps-dir" name="maps_directions_url" type="url" maxlength="500" spellcheck="false" value="{{ old('maps_directions_url', $settings['maps_directions_url'] ?? '') }}" placeholder="https://maps.app.goo.gl/...">
                    </div>
                    <div class="fld">
                        <label for="si-fb">Facebook page link (optional)</label>
                        <input class="input-box" id="si-fb" name="facebook_page_url" type="url" maxlength="500" spellcheck="false" value="{{ old('facebook_page_url', $settings['facebook_page_url'] ?? '') }}" placeholder="https://www.facebook.com/...">
                    </div>
                    <div class="fld">
                        <label for="si-messenger">Messenger link (optional)</label>
                        <input class="input-box" id="si-messenger" name="messenger_url" type="url" maxlength="500" spellcheck="false" value="{{ old('messenger_url', $settings['messenger_url'] ?? '') }}" placeholder="https://m.me/yourpage">
                        <span class="hint text-xs">Must start with https://m.me/ — adds a Messenger button in the hero and contact area.</span>
                    </div>
                </div>

                <div class="md:col-span-2 xl:col-span-3 flex flex-col gap-2.5 pt-1">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="font-semibold text-[13px] block">Business hours (Monday–Sunday, Asia/Manila)</span>
                            <span class="hint text-xs">Powers the live Open/Closed hero badge, bench details, footer, and FAQ. Leave all blank to hide.</span>
                        </div>
                        <button type="button" class="btn btn-q h-8 px-2.5 text-xs" @click="clearHours()">Clear all hours</button>
                    </div>
                    <div class="rounded-lg border border-[var(--border-row)] bg-[#FBFAF7] divide-y divide-[var(--border-row)]">
                        @foreach(($businessHoursDays ?? \App\Support\BusinessHours::DAYS) as $dayKey => $dayMeta)
                            <div class="px-3.5 py-2.5 grid grid-cols-1 sm:grid-cols-[130px_110px_1fr_1fr] gap-2.5 sm:gap-4 items-center">
                                <span class="font-semibold text-[13px] text-[var(--ink-primary)]">{{ $dayMeta['full'] }}</span>
                                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer select-none min-h-[36px]">
                                    <input type="hidden" name="business_hours_schedule[{{ $dayKey }}][closed]" value="0">
                                    <input type="checkbox"
                                           name="business_hours_schedule[{{ $dayKey }}][closed]"
                                           value="1"
                                           class="w-4 h-4 accent-[#C77700]"
                                           x-model="hours.{{ $dayKey }}.closed">
                                    Closed
                                </label>
                                <div class="flex items-center gap-2">
                                    <label for="bh-{{ $dayKey }}-open" class="text-xs text-[var(--ink-muted)] w-11 shrink-0">Open</label>
                                    <input id="bh-{{ $dayKey }}-open"
                                           type="time"
                                           name="business_hours_schedule[{{ $dayKey }}][open]"
                                           class="input-box flex-1 tabular-nums"
                                           x-model="hours.{{ $dayKey }}.open"
                                           :disabled="hours.{{ $dayKey }}.closed"
                                           :class="hours.{{ $dayKey }}.closed ? 'opacity-50' : ''">
                                </div>
                                <div class="flex items-center gap-2">
                                    <label for="bh-{{ $dayKey }}-close" class="text-xs text-[var(--ink-muted)] w-11 shrink-0">Close</label>
                                    <input id="bh-{{ $dayKey }}-close"
                                           type="time"
                                           name="business_hours_schedule[{{ $dayKey }}][close]"
                                           class="input-box flex-1 tabular-nums"
                                           x-model="hours.{{ $dayKey }}.close"
                                           :disabled="hours.{{ $dayKey }}.closed"
                                           :class="hours.{{ $dayKey }}.closed ? 'opacity-50' : ''">
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="md:col-span-2 xl:col-span-3 flex flex-col gap-2 pt-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold text-[13px]">Shop addresses (landing page &amp; branches)</span>
                        <button type="button" class="btn btn-q h-8 px-2.5 text-xs" @click="addShopAddress()">Add address</button>
                    </div>
                    <template x-for="(sAddr, sIdx) in shopAddresses" :key="sIdx">
                        <div class="flex items-center gap-2">
                            <input class="input-box flex-1" type="text" name="shop_addresses[]" :aria-label="'Branch address ' + (sIdx + 1)" x-model="shopAddresses[sIdx]" placeholder="Enter shop branch address" required>
                            <button type="button" class="sb text-xs text-[#9A2A14] shrink-0" x-show="shopAddresses.length > 1" :aria-label="'Remove branch address ' + (sIdx + 1)" @click="removeShopAddress(sIdx)">Remove</button>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        {{-- SECTION 2: REPAIR & INVENTORY DEFAULTS --}}
        <section class="panel min-w-0 p-6 flex flex-col gap-4">
            <div class="pb-3 border-b border-[var(--border-row)]">
                <h2 class="hd h2 m-0">Repair &amp; inventory defaults</h2>
                <p class="hint text-xs mt-1 mb-0">Default warranty coverage, stock alerts, and part pricing markup applied to new records.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-start">
                <div class="fld">
                    <label for="s4">Warranty length (days)</label>
                    <input class="input-box tabular-nums" id="s4" name="warranty_days" type="number" min="1" max="730" value="{{ old('warranty_days', $settings['warranty_days'] ?? \App\Models\Warranty::DEFAULT_DURATION_DAYS) }}" required>
                </div>
                <div class="fld">
                    <label for="s5">Low-stock alert level</label>
                    <input class="input-box tabular-nums" id="s5" name="default_reorder_level" type="number" min="0" max="999" value="{{ old('default_reorder_level', $settings['default_reorder_level'] ?? '2') }}" required>
                </div>
                <div class="fld">
                    <label for="s6">Default part markup (%)</label>
                    <input class="input-box tabular-nums" id="s6" name="default_part_markup_percent" type="number" step="0.01" min="0" max="500" value="{{ old('default_part_markup_percent', $settings['default_part_markup_percent'] ?? '10') }}" required>
                    <span class="hint text-xs">Added to supplier cost (e.g. ₱500 + 10% = ₱550).</span>
                </div>
            </div>
        </section>

        {{-- SECTION 3: EMAIL & NOTIFICATIONS --}}
        <section class="panel min-w-0 p-6 flex flex-col gap-5">
            <div class="flex items-center justify-between gap-3 flex-wrap pb-3 border-b border-[var(--border-row)]">
                <div>
                    <h2 class="hd h2 m-0">Email &amp; notifications</h2>
                    <p class="hint text-xs mt-1 mb-0">Control customer update notifications, sender details, and outgoing mail transport.</p>
                </div>
                <span class="text-xs font-bold px-2.5 py-1 rounded"
                      :class="mailer === 'smtp' ? 'bg-[#DDF0E3] text-[#17502F]' : 'bg-[#FFF3DA] text-[#8A5200]'"
                      x-text="mailer === 'smtp' ? 'Live SMTP Active' : 'Local Log Driver'">
                </span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
                {{-- Left column: Notification preferences & sender --}}
                <div class="flex flex-col gap-3.5">
                    <label class="flex gap-2.5 items-center min-h-[44px] font-semibold cursor-pointer">
                        <input type="checkbox"
                               name="notify_in_system"
                               value="1"
                               class="w-[18px] h-[18px] accent-[#C77700]"
                               {{ ($settings['notify_in_system'] ?? '1') === '1' ? 'checked' : '' }}>
                        Notify in the system
                    </label>

                    <div class="fld">
                        <span class="font-semibold text-[13px]">Send customer updates by</span>
                        <div class="flex flex-wrap gap-2 mt-1" role="group" aria-label="Customer update channel">
                            <button type="button"
                                    class="tab-pill"
                                    :aria-pressed="(channel === 'Email').toString()"
                                    :class="channel === 'Email' ? 'active' : ''"
                                    @click="channel = 'Email'">
                                Email
                            </button>
                            <button type="button"
                                    class="tab-pill"
                                    :aria-pressed="(channel === 'None').toString()"
                                    :class="channel === 'None' ? 'active' : ''"
                                    @click="channel = 'None'">
                                Disabled
                            </button>
                        </div>
                        <span class="hint text-xs mt-1">When Email is active, customers receive inquiry replies, status updates, and payment receipts.</span>
                    </div>

                    <div class="fld">
                        <label for="m-from-addr">From email address</label>
                        <input class="input-box" id="m-from-addr" name="mail_from_address" type="email" spellcheck="false" x-model="mailFromAddress" value="{{ $settings['mail_from_address'] ?? 'noreply@irepair.com' }}" required>
                    </div>
                    <div class="fld">
                        <label for="m-from-name">From name</label>
                        <input class="input-box" id="m-from-name" name="mail_from_name" type="text" x-model="mailFromName" value="{{ $settings['mail_from_name'] ?? 'iRepair Gadget Service Center' }}" required>
                    </div>
                </div>

                {{-- Right column: Mail delivery driver & SMTP --}}
                <div class="flex flex-col gap-3.5">
                    <div class="fld">
                        <span class="font-semibold text-[13px]">Outgoing mail driver</span>
                        <div class="flex flex-wrap gap-2 mt-1" role="group" aria-label="Outgoing mail driver">
                            <button type="button"
                                    class="tab-pill"
                                    :aria-pressed="(mailer === 'log').toString()"
                                    :class="mailer === 'log' ? 'active' : ''"
                                    @click="mailer = 'log'">
                                Log (Local / Testing)
                            </button>
                            <button type="button"
                                    class="tab-pill"
                                    :aria-pressed="(mailer === 'smtp').toString()"
                                    :class="mailer === 'smtp' ? 'active' : ''"
                                    @click="mailer = 'smtp'">
                                SMTP (Live Delivery)
                            </button>
                        </div>
                    </div>

                    <div x-show="mailer === 'log'" class="bg-[#FBFAF7] border border-[#EAE6DC] rounded-lg p-3.5 text-xs text-[#4F5D56] leading-relaxed">
                        <strong>Log driver active:</strong> Outgoing emails are written to <code class="bg-[#EFECE5] px-1 py-0.5 rounded text-[#111]">storage/logs/laravel.log</code>. No external mail server connection is needed.
                    </div>

                    <div x-show="mailer === 'smtp'" class="flex flex-col gap-3">
                        <div class="fld">
                            <label for="m-host">SMTP Host</label>
                            <input class="input-box" id="m-host" name="mail_host" type="text" x-model="mailHost" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ $settings['mail_host'] ?? 'smtp.gmail.com' }}" placeholder="e.g. smtp.gmail.com">
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="fld">
                                <label for="m-port">Port</label>
                                <input class="input-box tabular-nums" id="m-port" name="mail_port" type="number" min="1" max="65535" x-model="mailPort" value="{{ $settings['mail_port'] ?? '587' }}" placeholder="587">
                            </div>
                            <fieldset class="fld border-0 p-0 m-0 min-w-0">
                                <legend class="font-semibold text-[13px] mb-1.5">Encryption</legend>
                                <div class="flex gap-1.5 pt-0.5">
                                    @foreach(['tls', 'ssl', 'none'] as $enc)
                                        <button type="button"
                                                class="tab-pill text-xs flex-1 text-center"
                                                :aria-pressed="(encryption === '{{ $enc }}').toString()"
                                                :class="encryption === '{{ $enc }}' ? 'active' : ''"
                                                @click="encryption = '{{ $enc }}'">
                                            {{ strtoupper($enc) }}
                                        </button>
                                    @endforeach
                                </div>
                            </fieldset>
                        </div>

                        <div class="fld">
                            <label for="m-user">SMTP Username / Email</label>
                            <input class="input-box" id="m-user" name="mail_username" type="text" x-model="mailUsername" autocomplete="username" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ $settings['mail_username'] ?? '' }}" placeholder="username@example.com">
                        </div>

                        <div class="fld">
                            <div class="flex justify-between items-center mb-1">
                                <label for="m-pass" class="m-0">SMTP Password</label>
                                <button type="button"
                                        class="text-xs text-[#8A5200] font-semibold min-h-[36px] px-2 underline bg-transparent border-0 cursor-pointer"
                                        :aria-pressed="showPassword.toString()"
                                        :aria-label="showPassword ? 'Hide SMTP password' : 'Show SMTP password'"
                                        @click="showPassword = !showPassword"
                                        x-text="showPassword ? 'Hide' : 'Show'"></button>
                            </div>
                            <input class="input-box" id="m-pass" name="mail_password" x-model="mailPassword" autocomplete="new-password" :type="showPassword ? 'text' : 'password'" placeholder="{{ !empty($settings['mail_password']) ? '•••••••••••• (Leave blank to keep current)' : 'Enter password or app-specific password' }}">
                            <span class="hint text-xs">For Gmail, use a 16-character Google App Password.</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="btn btn-p">Save all settings</button>
        </div>
    </form>
</main>
@endsection
