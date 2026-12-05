@props(['newEstimate' => false, 'restoreInput' => false])

@php
    $defaultDecision = $newEstimate ? 'Pending' : '';
    $reviewEstimate = $errors->hasAny(['approved_total', 'estimate_version', 'estimated_parts', 'estimated_parts.*']);
    $decision = $restoreInput && ! $reviewEstimate ? old('decision', $defaultDecision) : $defaultDecision;
    $options = ['Approved' => 'Customer approved', 'Declined' => 'Customer declined'];
    if ($newEstimate) {
        $options['Pending'] = 'Waiting for customer decision';
    }
    $idPrefix = $newEstimate ? 'estimate' : 'saved-estimate';
@endphp

<div x-data="{ decision: @js($decision) }" class="flex flex-col gap-3">
    <fieldset class="min-w-0">
        <legend class="mb-1 text-sm font-semibold">Customer decision</legend>
        @unless($newEstimate)
            <p class="hint mb-2 mt-1 text-xs">The customer can also respond through their tracking link.</p>
        @endunless
        @foreach($options as $value => $label)
            <label class="flex min-h-9 w-fit cursor-pointer items-center gap-2 text-sm">
                <input type="radio" name="decision" value="{{ $value }}" class="accent-[var(--accent-amber-deep)]"
                       x-model="decision" @checked($decision === $value) required>
                {{ $label }}
            </label>
        @endforeach
    </fieldset>

    <div x-show="decision === 'Declined'" x-cloak class="fld">
        <label for="{{ $idPrefix }}-decision-notes">Reason for declining (optional)</label>
        <textarea id="{{ $idPrefix }}-decision-notes" name="decision_notes" rows="2"
                  class="input-box" maxlength="1000" :disabled="decision !== 'Declined'">{{ $restoreInput ? old('decision_notes') : '' }}</textarea>
    </div>

    @if($restoreInput && $errors->any())
        <ul role="alert" class="m-0 list-disc pl-4 text-sm text-[var(--status-danger-fg)]">
            @foreach($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <div class="flex flex-col items-end gap-1">
        <button type="submit" class="btn {{ $newEstimate ? 'estimate-submit' : 'btn-p min-h-10 w-full whitespace-normal sm:w-auto' }}"
                x-text="({ Approved: 'Confirm & Continue to Repair Progress', Declined: 'Confirm Customer Declined', Pending: 'Save & Await Approval' })[decision] || 'Confirm Customer Decision'">
            {{ $newEstimate ? 'Save & Await Approval' : 'Confirm Customer Decision' }}
        </button>
        {{ $slot }}
    </div>
</div>
