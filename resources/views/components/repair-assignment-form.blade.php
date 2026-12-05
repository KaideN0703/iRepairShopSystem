@props(['ticket', 'technicians', 'inDialog' => false])
@php
    $reassign = $ticket->technician_id !== null;
    $failed = (int) old('assignment_ticket_id') === $ticket->id && $errors->hasAny(['technician_id', 'reason']);
    $selected = $failed ? old('technician_id') : ($reassign ? null : $ticket->diagnosed_by_user_id);
@endphp

<form action="{{ route('repairs.assign', $ticket) }}" method="POST" class="flex flex-wrap items-end gap-3">
    @csrf
    <input type="hidden" name="assignment_ticket_id" value="{{ $ticket->id }}">
    @if($failed)
        <p role="alert" class="w-full text-sm text-[var(--status-danger-fg)]">{{ $errors->first('technician_id') ?: $errors->first('reason') }}</p>
    @endif
    <div class="fld flex-1 basis-48 min-w-0">
        <label for="assign-tech-{{ $ticket->id }}">{{ $reassign ? 'Reassign to' : 'Assign repair technician' }}</label>
        <select id="assign-tech-{{ $ticket->id }}" name="technician_id" class="input-box w-full" required @if($inDialog) autofocus @endif>
            <option value="">Select technician…</option>
            @foreach($technicians as $tech)
                @if($tech->id !== $ticket->technician_id)
                    <option value="{{ $tech->id }}" @selected((string) $selected === (string) $tech->id)>
                        {{ $tech->name }} · {{ $tech->specialty ?: 'General' }} · {{ $tech->active_repairs_count }} active{{ $tech->id === $ticket->diagnosed_by_user_id ? ' · Diagnosed device' : '' }}
                    </option>
                @endif
            @endforeach
        </select>
    </div>
    @if($reassign)
        <div class="fld flex-1 basis-48 min-w-0">
            <label for="assign-reason-{{ $ticket->id }}">Reassignment reason</label>
            <input id="assign-reason-{{ $ticket->id }}" name="reason" type="text" class="input-box w-full" maxlength="1000" value="{{ $failed ? old('reason') : '' }}" required>
        </div>
    @endif
    <div class="flex flex-wrap justify-end gap-2">
        {{ $slot }}
        <button type="submit" class="btn btn-p">{{ $reassign ? 'Confirm reassignment' : 'Confirm assignment' }}</button>
    </div>
</form>
