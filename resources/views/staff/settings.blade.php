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
    <x-page-header title="Settings" description="Manage shop details shown on the public site, repair defaults, and outgoing email delivery." />

    @if($errors->any())
        <x-alert variant="danger">{{ $errors->first() }}</x-alert>
    @endif

    <form action="{{ route('settings.update') }}" method="POST" class="flex flex-col gap-6" autocomplete="off">
        @csrf

        {{-- SECTION 1: SHOP PROFILE & PUBLIC INFORMATION --}}
        <section class="panel min-w-0 p-6 flex flex-col gap-5">
            <div class="pb-3 border-b border-[var(--border-row)]">
                <h2 class="hd h2 m-0">Shop profile &amp; public information</h2>
                <p class="hint text-xs mt-1 mb-0">Used on the public landing page, map section, footer, receipts, and outgoing emails. Leave optional fields blank to hide them.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <x-field label="Shop name" name="shop_name" id="s1" :value="old('shop_name', $settings['shop_name'] ?? 'iRepair Gadget Service Center')" required />
                <x-field label="Branch (optional)" name="branch_name" id="s2" :value="old('branch_name', $settings['branch_name'] ?? '')" />
                <x-field label="Shop tagline" name="shop_tagline" id="si-tagline" class="md:col-span-2 xl:col-span-1" maxlength="255" :value="old('shop_tagline', $settings['shop_tagline'] ?? '')" placeholder="Phone, tablet, and laptop repair, diagnosed first and quoted before work starts." />

                <x-field label="Public phone 1" name="shop_phone_1" id="si-phone-1" type="tel" maxlength="50" :value="old('shop_phone_1', $settings['shop_phone_1'] ?? '')" placeholder="0976 066 6634" />
                <x-field label="Public phone 2 (optional)" name="shop_phone_2" id="si-phone-2" type="tel" maxlength="50" :value="old('shop_phone_2', $settings['shop_phone_2'] ?? '')" placeholder="0927 838 2900" />
                <x-field label="Internal contact number" name="contact_number" id="s3" type="tel" autocomplete="tel" :value="old('contact_number', $settings['contact_number'] ?? '')" placeholder="0917-555-0100" />

                <x-field label="Public email (optional)" name="shop_email" id="si-email" type="email" maxlength="255" spellcheck="false" :value="old('shop_email', $settings['shop_email'] ?? '')" placeholder="Leave blank if not shown publicly" />
                <x-field label="Landmark (optional)" name="shop_landmark" id="si-landmark" maxlength="255" :value="old('shop_landmark', $settings['shop_landmark'] ?? '')" placeholder="e.g. Across from City Hall, 2nd floor" />
                <x-field label="Public repair warranty note (optional)" name="warranty_text" id="si-warranty" class="md:col-span-2 xl:col-span-1" maxlength="150" :value="old('warranty_text', $settings['warranty_text'] ?? '')" placeholder="e.g. 30-day warranty on replaced parts"
                         hint="Shown in Why Choose Us and FAQ only when filled (max 150 chars)." />

                <x-field label="Accepted payment methods" name="payment_methods_text" id="si-payments" class="md:col-span-2 xl:col-span-3" maxlength="255" :value="old('payment_methods_text', $settings['payment_methods_text'] ?? \App\Models\ShopSetting::DEFAULT_PAYMENT_METHODS)" placeholder="Cash, GCash, or bank transfer."
                         hint="Used across the footer, Why Choose Us, and Shop Workflow. Defaults to “Cash, GCash, or bank transfer.” if left blank." />

                <div class="md:col-span-2 xl:col-span-3 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-field label="Google Maps embed URL" name="maps_embed_url" id="si-maps-embed" type="url" maxlength="1000" spellcheck="false" :value="old('maps_embed_url', $settings['maps_embed_url'] ?? '')" placeholder="https://maps.google.com/maps?..." />
                    <x-field label="Google Maps directions link" name="maps_directions_url" id="si-maps-dir" type="url" maxlength="500" spellcheck="false" :value="old('maps_directions_url', $settings['maps_directions_url'] ?? '')" placeholder="https://maps.app.goo.gl/..." />
                    <x-field label="Facebook page link (optional)" name="facebook_page_url" id="si-fb" type="url" maxlength="500" spellcheck="false" :value="old('facebook_page_url', $settings['facebook_page_url'] ?? '')" placeholder="https://www.facebook.com/..." />
                    <x-field label="Messenger link (optional)" name="messenger_url" id="si-messenger" type="url" maxlength="500" spellcheck="false" :value="old('messenger_url', $settings['messenger_url'] ?? '')" placeholder="https://m.me/yourpage"
                             hint="Must start with https://m.me/ — adds a Messenger button in the hero and contact area." />
                </div>

                <div class="md:col-span-2 xl:col-span-3 flex flex-col gap-2.5 pt-1">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="font-semibold text-[13px] block">Business hours (Monday–Sunday, Asia/Manila)</span>
                            <span class="hint text-xs">Powers the live Open/Closed hero badge, bench details, footer, and FAQ. Leave all blank to hide.</span>
                        </div>
                        <x-button size="sm" x-on:click="clearHours()">Clear all hours</x-button>
                    </div>
                    <div class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] divide-y divide-[var(--border-row)]">
                        @foreach(($businessHoursDays ?? \App\Support\BusinessHours::DAYS) as $dayKey => $dayMeta)
                            <div class="px-3.5 py-2.5 grid grid-cols-1 sm:grid-cols-[130px_110px_1fr_1fr] gap-2.5 sm:gap-4 items-center">
                                <span class="font-semibold text-[13px] text-[var(--ink-primary)]">{{ $dayMeta['full'] }}</span>
                                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer select-none min-h-[36px]">
                                    <input type="hidden" name="business_hours_schedule[{{ $dayKey }}][closed]" value="0">
                                    <input type="checkbox"
                                           name="business_hours_schedule[{{ $dayKey }}][closed]"
                                           value="1"
                                           class="w-4 h-4"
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
                        <x-button size="sm" icon="plus" x-on:click="addShopAddress()">Add address</x-button>
                    </div>
                    <template x-for="(sAddr, sIdx) in shopAddresses" :key="sIdx">
                        <div class="flex items-center gap-2">
                            <input class="input-box flex-1" type="text" name="shop_addresses[]" :aria-label="'Branch address ' + (sIdx + 1)" x-model="shopAddresses[sIdx]" placeholder="Enter shop branch address" required>
                            <x-button variant="danger-outline" size="sm" class="shrink-0" x-show="shopAddresses.length > 1" x-bind:aria-label="'Remove branch address ' + (sIdx + 1)" x-on:click="removeShopAddress(sIdx)">Remove</x-button>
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
                <x-field label="Warranty length (days)" name="warranty_days" id="s4" type="number" control-class="tabular-nums" min="1" max="730" :value="old('warranty_days', $settings['warranty_days'] ?? \App\Models\Warranty::DEFAULT_DURATION_DAYS)" required />
                <x-field label="Low-stock alert level" name="default_reorder_level" id="s5" type="number" control-class="tabular-nums" min="0" max="999" :value="old('default_reorder_level', $settings['default_reorder_level'] ?? '2')" required />
                <x-field label="Default part markup (%)" name="default_part_markup_percent" id="s6" type="number" control-class="tabular-nums" step="0.01" min="0" max="500" :value="old('default_part_markup_percent', $settings['default_part_markup_percent'] ?? '10')" required
                         hint="Added to supplier cost (e.g. ₱500 + 10% = ₱550)." />
            </div>
        </section>

        {{-- SECTION 3: EMAIL & NOTIFICATIONS --}}
        <section class="panel min-w-0 p-6 flex flex-col gap-5">
            <div class="pb-3 border-b border-[var(--border-row)]">
                <h2 class="hd h2 m-0">Email &amp; notifications</h2>
                <p class="hint text-xs mt-1 mb-0">Control customer update notifications, sender details, and outgoing mail transport.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
                {{-- Left column: notification preferences & sender --}}
                <div class="flex flex-col gap-3.5">
                    <label class="flex gap-2.5 items-center min-h-[44px] font-semibold cursor-pointer">
                        <input type="checkbox"
                               name="notify_in_system"
                               value="1"
                               class="w-[18px] h-[18px]"
                               {{ ($settings['notify_in_system'] ?? '1') === '1' ? 'checked' : '' }}>
                        Notify in the system
                    </label>

                    <x-choice-group legend="Send customer updates by" name="notification_channel" x-model="channel"
                                    :options="['Email' => 'Email', 'None' => 'Disabled']"
                                    hint="When Email is active, customers receive inquiry replies, status updates, and payment receipts." />

                    <x-field label="From email address" name="mail_from_address" id="m-from-addr" type="email" spellcheck="false" x-model="mailFromAddress" :value="$settings['mail_from_address'] ?? 'noreply@irepair.com'" required />
                    <x-field label="From name" name="mail_from_name" id="m-from-name" x-model="mailFromName" :value="$settings['mail_from_name'] ?? 'iRepair Gadget Service Center'" required />
                </div>

                {{-- Right column: mail delivery driver & SMTP --}}
                <div class="flex flex-col gap-3.5">
                    <x-choice-group legend="Outgoing mail driver" name="mail_mailer" x-model="mailer"
                                    :options="['log' => 'Log (local / testing)', 'smtp' => 'SMTP (live delivery)']" />

                    <x-alert x-show="mailer === 'log'">
                        Outgoing emails are written to <code class="font-mono">storage/logs/laravel.log</code>. No mail server connection is needed.
                    </x-alert>

                    <div x-show="mailer === 'smtp'" class="flex flex-col gap-3">
                        <x-field label="SMTP host" name="mail_host" id="m-host" x-model="mailHost" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" :value="$settings['mail_host'] ?? 'smtp.gmail.com'" placeholder="e.g. smtp.gmail.com" />

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <x-field label="Port" name="mail_port" id="m-port" type="number" control-class="tabular-nums" min="1" max="65535" x-model="mailPort" :value="$settings['mail_port'] ?? '587'" placeholder="587" />
                            <x-choice-group legend="Encryption" name="mail_encryption" x-model="encryption"
                                            :options="['tls' => 'TLS', 'ssl' => 'SSL', 'none' => 'None']" />
                        </div>

                        <x-field label="SMTP username / email" name="mail_username" id="m-user" x-model="mailUsername" autocomplete="username" autocorrect="off" autocapitalize="none" spellcheck="false" :value="$settings['mail_username'] ?? ''" placeholder="username@example.com" />

                        <div class="fld">
                            <div class="flex justify-between items-center">
                                <label for="m-pass">SMTP password</label>
                                <button type="button"
                                        class="lkb text-xs"
                                        :aria-pressed="showPassword.toString()"
                                        :aria-label="showPassword ? 'Hide SMTP password' : 'Show SMTP password'"
                                        @click="showPassword = !showPassword"
                                        x-text="showPassword ? 'Hide' : 'Show'"></button>
                            </div>
                            <input class="input-box" id="m-pass" name="mail_password" x-model="mailPassword" autocomplete="new-password" aria-describedby="m-pass-hint" :type="showPassword ? 'text' : 'password'" placeholder="{{ !empty($settings['mail_password']) ? '•••••••••••• (Leave blank to keep current)' : 'Enter password or app-specific password' }}">
                            <p id="m-pass-hint" class="fld-hint">For Gmail, use a 16-character Google App Password.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <x-button variant="primary" type="submit">Save all settings</x-button>
        </div>
    </form>
</main>
@endsection
