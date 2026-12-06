{{--
    Role-based staff navigation, rendered in the desktop sidebar and in the mobile sheet.
    Expects $navGroups (App\Support\StaffNavigation::groups()) and $navIdPrefix for unique ids.
--}}
<nav aria-label="Main" class="side-nav">
    @foreach($navGroups as $group)
        @php
            $groupId = $navIdPrefix.'-grp-'.$loop->index;
            $groupHasActive = collect($group['items'])->contains('active', true);
        @endphp
        <div class="side-group"
             @if($group['collapsible'])
                 x-data="{ open: @js($groupHasActive) || localStorage.getItem('nav-group:{{ Str::slug($group['label']) }}') === 'open' }"
                 x-init="$watch('open', value => localStorage.setItem('nav-group:{{ Str::slug($group['label']) }}', value ? 'open' : 'closed'))"
             @endif>
            @if($group['collapsible'])
                <button type="button" class="grp grp-toggle" @click="open = !open" :aria-expanded="String(open)" aria-controls="{{ $groupId }}">
                    <span class="grp-label">{{ $group['label'] }}</span>
                    <x-icon name="chevron-down" class="grp-chevron" x-bind:class="open && 'is-open'" />
                </button>
            @else
                <div class="grp" id="{{ $groupId }}-label"><span class="grp-label">{{ $group['label'] }}</span></div>
            @endif

            <ul class="side-list" id="{{ $groupId }}"
                @if($group['collapsible']) x-show="open" @unless($groupHasActive) x-cloak @endunless aria-label="{{ $group['label'] }}"
                @else aria-labelledby="{{ $groupId }}-label" @endif>
                @foreach($group['items'] as $item)
                    <li>
                        <a href="{{ $item['url'] }}"
                           class="ni {{ $item['active'] ? 'on' : '' }}"
                           data-tip="{{ $item['label'] }}" data-tip-when="collapsed"
                           @if($item['active']) aria-current="page" @endif>
                            <x-icon :name="$item['icon']" />
                            <span class="ni-label">{{ $item['label'] }}</span>
                            @if($item['badge'] > 0)
                                <span class="bd"><span class="visually-hidden">, </span>{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>

<div class="side-foot">
    <a href="{{ route('portal.track') }}" target="_blank" rel="noopener" class="ni" data-tip="Customer portal (opens in a new tab)" data-tip-when="collapsed">
        <x-icon name="external-link" />
        <span class="ni-label">Customer portal</span>
    </a>
</div>
