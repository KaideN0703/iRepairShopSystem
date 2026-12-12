{{--
    One optional photo for a message (shadcn Input type=file): a button-styled picker, a thumbnail of the
    chosen file and Remove. Keeps its own preview state; the page checks the file through the form field.
--}}
@props([
    'id',
    'name' => 'attachment',
    'label' => 'Attach photo',
    'accept' => 'image/jpeg,image/png,image/webp',
])

<div x-data="{ preview: '' }" {{ $attributes->class('flex items-center gap-2.5 flex-wrap') }}>
    <input id="{{ $id }}" name="{{ $name }}" type="file" accept="{{ $accept }}" class="sr-only peer" x-ref="file"
           x-on:change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : ''">
    <label for="{{ $id }}" class="btn btn-q btn-sm cursor-pointer peer-focus-visible:outline-2 peer-focus-visible:outline-[var(--accent-amber-deep)] peer-focus-visible:outline-offset-2">
        <x-icon name="image" class="w-4 h-4 shrink-0" />
        <span x-text="preview ? 'Change photo' : @js($label)">{{ $label }}</span>
    </label>
    <div x-show="preview" x-cloak class="flex items-center gap-2">
        <img x-bind:src="preview" alt="Selected photo preview" class="w-10 h-10 object-cover rounded border border-[var(--border-panel)]">
        <x-button size="sm" variant="danger-outline" x-on:click="preview = ''; $refs.file.value = ''">Remove</x-button>
    </div>
</div>
