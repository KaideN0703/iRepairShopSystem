@props(['prefix'])

<fieldset x-show="method !== 'Cash'" x-cloak class="m-0 flex min-w-0 flex-col gap-2 border-0 p-0">
    <legend class="sr-only">Verify electronic payment</legend>
    <div class="fld">
        <label for="{{ $prefix }}-reference">Transaction reference</label>
        <input id="{{ $prefix }}-reference" name="payment_reference" class="input-box" value="{{ old('payment_reference') }}" maxlength="150"
               :required="method !== 'Cash'" :disabled="method === 'Cash'"
               @error('payment_reference') aria-invalid="true" aria-describedby="{{ $prefix }}-reference-error" @enderror>
        @error('payment_reference')
            <p id="{{ $prefix }}-reference-error" class="m-0 text-xs text-[var(--status-danger-fg)]" role="alert">{{ $message }}</p>
        @enderror
    </div>
    <label class="flex items-start gap-2 text-sm">
        <input type="checkbox" name="payment_verified" value="1" class="mt-1" @checked(old('payment_verified'))
               :required="method !== 'Cash'" :disabled="method === 'Cash'"
               @error('payment_verified') aria-invalid="true" aria-describedby="{{ $prefix }}-verified-error" @enderror>
        I verified the amount and transaction reference in the shop’s receiving account.
    </label>
    @error('payment_verified')
        <p id="{{ $prefix }}-verified-error" class="m-0 text-xs text-[var(--status-danger-fg)]" role="alert">{{ $message }}</p>
    @enderror
</fieldset>
