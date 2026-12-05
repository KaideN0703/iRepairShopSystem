@props(['links'])

@if($links !== [] || $slot->isNotEmpty())
    <button type="button" id="repair-documents-trigger" class="btn btn-q min-h-[44px] px-3 text-xs" popovertarget="repair-documents">
        <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
        Documents
    </button>
    <div id="repair-documents" popover="auto" class="repair-popover-menu max-h-[60dvh] overflow-y-auto" aria-labelledby="repair-documents-trigger">
        @foreach($links as $document)
            <a href="{{ $document['url'] }}" class="repair-popover-item">{{ $document['label'] }}</a>
        @endforeach
        {{ $slot }}
    </div>
@endif
