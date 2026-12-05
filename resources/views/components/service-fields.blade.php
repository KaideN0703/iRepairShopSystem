@props(['categories', 'prefix', 'editing' => false])

<div class="fld">
    <label for="{{ $prefix }}-name">Service name</label>
    <input id="{{ $prefix }}-name" name="name" @if($editing) x-model="editService.name" @endif type="text" class="input-box" placeholder="e.g. Camera Lens Replacement" required>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
    <div class="fld">
        <label for="{{ $prefix }}-cat">Category</label>
        <select id="{{ $prefix }}-cat" name="category" @if($editing) x-model="editService.category" @endif class="input-box" required>
            @foreach($categories as $cat)
                <option value="{{ $cat }}">{{ $cat }}</option>
            @endforeach
        </select>
    </div>
    <div class="fld">
        <label for="{{ $prefix }}-price">Starting price in ₱ (optional)</label>
        <input id="{{ $prefix }}-price" name="estimated_price" @if($editing) x-model="editService.estimated_price" @endif type="number" step="0.01" min="0" class="input-box" placeholder="Leave blank for diagnosis">
    </div>
</div>
<div class="fld">
    <label for="{{ $prefix }}-desc">Short description</label>
    <input id="{{ $prefix }}-desc" name="description" @if($editing) x-model="editService.description" @endif type="text" class="input-box" placeholder="Brief description shown under the service name on the landing page">
</div>
<div class="flex flex-wrap gap-4 pt-1">
    <label class="flex items-center gap-2 text-sm font-semibold cursor-pointer">
        <input type="checkbox" name="is_popular" @if($editing) x-model="editService.is_popular" @endif value="1" class="w-4 h-4 accent-[#C77700]">
        Feature in Popular tab
    </label>
    <label class="flex items-center gap-2 text-sm font-semibold cursor-pointer">
        <input type="checkbox" name="is_active" @if($editing) x-model="editService.is_active" @endif value="1" class="w-4 h-4 accent-[#C77700]" @checked(! $editing)>
        Active on landing page
    </label>
</div>
