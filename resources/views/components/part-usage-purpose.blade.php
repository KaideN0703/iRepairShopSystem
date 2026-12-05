@props(['prefix'])
<div x-data="{ scope: @js(old('part_scope', '')) }" class="flex flex-col gap-2">
    <div class="fld">
        <label for="{{ $prefix }}-scope">How does this part relate to the estimate?</label>
        <select id="{{ $prefix }}-scope" class="input-box" name="part_scope" x-model="scope" required>
            <option value="">Select use</option>
            @foreach(\App\Models\StockMovement::REPAIR_PART_SCOPES as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="fld" x-show="scope === 'substitute' || scope === 'additional'" x-cloak>
        <label for="{{ $prefix }}-reason">Reason for the change</label>
        <input id="{{ $prefix }}-reason" name="part_reason" class="input-box" maxlength="500" value="{{ old('part_reason') }}"
               :disabled="scope !== 'substitute' && scope !== 'additional'" :required="scope === 'substitute' || scope === 'additional'">
        <p class="hint text-xs">If the price changes, send a revised estimate for customer approval.</p>
    </div>
</div>
