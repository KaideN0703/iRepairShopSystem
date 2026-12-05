@extends('layouts.staff')
@section('title', 'Settings')
@section('crumb', 'Settings')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-12 flex flex-col gap-6"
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
        <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Settings</h1>
    </header>

    <form action="{{ route('settings.update') }}" method="POST" class="flex flex-col gap-6" autocomplete="off">
        @csrf
        <input type="hidden" name="notification_channel" :value="channel">
        <input type="hidden" name="mail_mailer" :value="mailer">
        <input type="hidden" name="mail_encryption" :value="encryption">

        <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-5 items-start">
            {{-- PANEL 1: SHOP PROFILE --}}
            <section class="panel min-w-0 p-6 flex flex-col gap-3.5">
                <h2 class="hd h2">Shop profile</h2>
                <div class="fld">
                    <label for="s1">Shop name</label>
                    <input class="input-box" id="s1" name="shop_name" type="text" value="{{ $settings['shop_name'] ?? 'iRepair Gadget Service Center' }}" required>
                </div>
                <div class="fld">
                    <label for="s2">Branch (optional)</label>
                    <input class="input-box" id="s2" name="branch_name" type="text" value="{{ $settings['branch_name'] ?? '' }}">
                </div>
                <div class="fld">
                    <label for="s3">Contact number</label>
                    <input class="input-box" id="s3" name="contact_number" type="tel" autocomplete="tel" value="{{ $settings['contact_number'] ?? '' }}" placeholder="0917-555-0100">
                </div>

                <div class="flex flex-col gap-2">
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

                <h2 class="hd h2 mt-4 mb-1">Repair defaults</h2>
                <div class="fld">
                    <label for="s4">Warranty length in days</label>
                    <input class="input-box" id="s4" name="warranty_days" type="number" min="1" max="730" value="{{ $settings['warranty_days'] ?? \App\Models\Warranty::DEFAULT_DURATION_DAYS }}" required>
                </div>
                <div class="fld">
                    <label for="s5">Low-stock alert, default level</label>
                    <input class="input-box" id="s5" name="default_reorder_level" type="number" min="0" max="999" value="{{ $settings['default_reorder_level'] ?? '2' }}" required>
                </div>
                <div class="fld">
                    <label for="s6">Default part markup (%)</label>
                    <input class="input-box tabular-nums" id="s6" name="default_part_markup_percent" type="number" step="0.01" min="0" max="500" value="{{ $settings['default_part_markup_percent'] ?? '10' }}" required>
                    <span class="hint text-xs">Automatically added to supplier cost when pricing Batteries &amp; LCDs for customers (e.g. ₱500 + 10% = ₱550).</span>
                </div>
            </section>

            {{-- PANEL 2: NOTIFICATIONS --}}
            <section class="panel min-w-0 p-6 flex flex-col gap-3">
                <h2 class="hd h2 mb-1">Customer notifications</h2>
                <label class="flex gap-2.5 items-center min-h-[44px] font-semibold cursor-pointer">
                    <input type="checkbox"
                           name="notify_in_system"
                           value="1"
                           class="w-[18px] h-[18px] accent-[#C77700]"
                           {{ ($settings['notify_in_system'] ?? '1') === '1' ? 'checked' : '' }}>
                    Notify in the system
                </label>

                <div class="hint mt-1">Send customer updates by</div>
                <div class="flex flex-wrap gap-2" role="group" aria-label="Customer update channel">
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
                <p class="hint text-xs mt-1">
                    When Email is active, customers automatically receive ready-for-pickup notifications, staff chat replies, and payment receipts.
                </p>

                <h2 class="hd h2 mt-4 mb-1">Email sender details</h2>
                <div class="fld">
                    <label for="m-from-addr">From email address</label>
                    <input class="input-box" id="m-from-addr" name="mail_from_address" type="email" spellcheck="false" x-model="mailFromAddress" value="{{ $settings['mail_from_address'] ?? 'noreply@irepair.com' }}" required>
                </div>
                <div class="fld">
                    <label for="m-from-name">From name</label>
                    <input class="input-box" id="m-from-name" name="mail_from_name" type="text" x-model="mailFromName" value="{{ $settings['mail_from_name'] ?? 'iRepair Gadget Service Center' }}" required>
                </div>
            </section>

            {{-- PANEL 3: EMAIL DELIVERY & SMTP CONFIGURATION --}}
            <section class="panel min-w-0 lg:col-span-2 xl:col-span-1 p-6 flex flex-col gap-3.5">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <h2 class="hd h2 m-0">Email delivery driver</h2>
                    <span class="text-xs font-bold px-2.5 py-1 rounded"
                          :class="mailer === 'smtp' ? 'bg-[#DDF0E3] text-[#17502F]' : 'bg-[#FFF3DA] text-[#8A5200]'"
                          x-text="mailer === 'smtp' ? 'Live SMTP Active' : 'Local Log Driver'">
                    </span>
                </div>

                <div class="hint">Select how outgoing emails are transported</div>
                <div class="flex flex-wrap gap-2" role="group" aria-label="Outgoing mail driver">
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

                <div x-show="mailer === 'log'" class="bg-[#FBFAF7] border border-[#EAE6DC] rounded-lg p-3.5 text-xs text-[#4F5D56] leading-relaxed">
                    <strong>Log driver active:</strong> Outgoing emails (receipts, status updates, customer replies) are written directly to <code class="bg-[#EFECE5] px-1 py-0.5 rounded text-[#111]">storage/logs/laravel.log</code>. No external mail server connection is needed.
                </div>

                <div x-show="mailer === 'smtp'" class="flex flex-col gap-3">
                    <div class="fld">
                        <label for="m-host">SMTP Host</label>
                        <input class="input-box" id="m-host" name="mail_host" type="text" x-model="mailHost" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ $settings['mail_host'] ?? 'smtp.gmail.com' }}" placeholder="e.g. smtp.gmail.com or sandbox.smtp.mailtrap.io">
                    </div>

                    <div class="flex gap-3 flex-wrap">
                        <div class="fld flex-1">
                            <label for="m-port">Port</label>
                            <input class="input-box" id="m-port" name="mail_port" type="number" min="1" max="65535" x-model="mailPort" value="{{ $settings['mail_port'] ?? '587' }}" placeholder="587">
                        </div>
                        <fieldset class="fld flex-1 border-0 p-0 m-0 min-w-0">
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
            </section>
        </div>

        <div>
            <button type="submit" class="btn btn-p">Save all settings</button>
        </div>
    </form>

    {{-- TEST EMAIL CARD --}}
    <section class="panel p-6 max-w-[640px]">
        <h2 class="hd h2 text-xl mb-1">Send a test email</h2>
        <p class="hint text-sm mt-0 mb-4">
            Verify that your mail delivery pipeline, credentials, and network connection are working properly.
        </p>

        <form action="{{ route('settings.test-email') }}" method="POST" class="flex flex-wrap gap-3 items-end">
            @csrf
            <input type="hidden" name="mail_mailer" :value="mailer">
            <input type="hidden" name="mail_from_address" :value="mailFromAddress">
            <input type="hidden" name="mail_from_name" :value="mailFromName">
            <input type="hidden" name="mail_host" :value="mailHost">
            <input type="hidden" name="mail_port" :value="mailPort">
            <input type="hidden" name="mail_encryption" :value="encryption">
            <input type="hidden" name="mail_username" :value="mailUsername">
            <input type="hidden" name="mail_password" :value="mailPassword">
            <div class="fld flex-1 min-w-[240px]">
                <label for="test-email-inp">Recipient email</label>
                <input class="input-box"
                       id="test-email-inp"
                       name="test_email"
                       type="email"
                       autocomplete="email"
                       spellcheck="false"
                       value="{{ old('test_email', auth()->user()?->email ?? 'admin@irepair.com') }}"
                       placeholder="you@example.com"
                       required>
            </div>
            <button type="submit" class="btn btn-q">
                Send test email
            </button>
        </form>
    </section>
</main>
@endsection
