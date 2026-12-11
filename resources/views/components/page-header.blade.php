{{--
    Page heading: one h1 size for every staff page, an optional line of context,
    an optional meta slot beside the title (e.g. a read-only chip) and an actions slot.
--}}
@props([
    'title',
    'description' => null,
])

<header {{ $attributes->class('page-header no-print') }}>
    <div class="min-w-0">
        <div class="page-title-row">
            <h1 class="hd page-title">{{ $title }}</h1>
            {{ $meta ?? '' }}
        </div>
        @if($description)
            <p class="page-description">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div {{ $actions->attributes->class('page-actions') }}>{{ $actions }}</div>
    @endisset
</header>
