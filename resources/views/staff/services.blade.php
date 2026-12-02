@extends('layouts.staff')
@section('title', 'Services')
@section('crumb', 'Services')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          addModal: false,
          editModal: false,
          editService: {
              id: null,
              name: '',
              category: 'Repair',
              description: '',
              estimated_price: '',
              is_popular: false,
              is_active: true
          },
          openEdit(svc) {
              this.editService = {
                  id: svc.id,
                  name: svc.name || '',
                  category: svc.category || 'Repair',
                  description: svc.description || '',
                  estimated_price: svc.estimated_price !== null && svc.estimated_price !== undefined ? svc.estimated_price : '',
                  is_popular: Boolean(svc.is_popular),
                  is_active: Boolean(svc.is_active)
              };
              this.editModal = true;
          }
      }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Repair Services Catalog</h1>
            <p class="hint mt-1 mb-0 text-sm">Manage services displayed on the public landing page and inquiry form.</p>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('services.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    @if($categoryFilter !== '')
                        <input type="hidden" name="category" value="{{ $categoryFilter }}">
                    @endif
                    <label for="services-search" class="visually-hidden">Search services</label>
                    <input id="services-search" class="input-box w-full sm:w-60" type="search" name="q" placeholder="Search service name or issue" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '' || $categoryFilter !== '')
                        <a href="{{ route('services.index') }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            <button type="button" class="btn btn-p" @click="addModal = true">Add service</button>
        </div>
    </header>

    @if($errors->any())
        <div role="alert" class="px-4 py-3 rounded-lg bg-[#FCE8E6] border border-[#9A2A14] text-[#9A2A14] text-sm font-semibold">
            {{ $errors->first() }}
        </div>
    @endif

    <section class="grid grid-cols-2 lg:grid-cols-4 gap-3" aria-label="Services summary">
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $totalCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Total services</span>
            <span class="hint text-xs">Across {{ count($categories) }} categories</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block text-[#17502F] tabular-nums">{{ $activeCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Active on landing page</span>
            <span class="hint text-xs">Visible to customers</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block text-[#8A5200] tabular-nums">{{ $popularCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Popular / Featured</span>
            <span class="hint text-xs">Shown in initial view</span>
        </div>
        <div class="panel px-5 py-4 flex items-center justify-between gap-2">
            <div>
                <span class="font-semibold block text-sm">Public page</span>
                <span class="hint text-xs">Verify catalog live</span>
            </div>
            <a href="{{ route('home') }}#services" target="_blank" rel="noopener" class="sb shrink-0">View site</a>
        </div>
    </section>

    <div class="flex flex-wrap gap-2" role="navigation" aria-label="Filter services by category">
        <a href="{{ route('services.index', array_filter(['q' => $search ?: null])) }}"
           class="tab-pill no-underline {{ $categoryFilter === '' ? 'active' : '' }}">All ({{ $totalCount }})</a>
        @foreach($categories as $cat)
            <a href="{{ route('services.index', array_filter(['category' => $cat, 'q' => $search ?: null])) }}"
               class="tab-pill no-underline {{ $categoryFilter === $cat ? 'active' : '' }}">{{ $cat }}</a>
        @endforeach
    </div>

    <section class="panel">
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="services-table-caption">
            <table class="shop-table min-w-[760px]">
                <caption id="services-table-caption" class="visually-hidden">Repair services catalog</caption>
                <thead>
                    <tr>
                        <th scope="col">Service</th>
                        <th scope="col">Category</th>
                        <th scope="col">Description</th>
                        <th scope="col">Starting Price</th>
                        <th scope="col">Visibility</th>
                        <th scope="col" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($services as $svc)
                        <tr>
                            <td class="font-semibold">
                                {{ $svc->name }}
                                @if($svc->is_popular)
                                    <span class="chip wp ml-1 text-[10px]">Popular</span>
                                @endif
                            </td>
                            <td>
                                <span class="chip {{ $svc->category === 'Remove' ? 'rc' : ($svc->category === 'Replace' ? 'dg' : 'ur') }}">{{ $svc->category }}</span>
                            </td>
                            <td class="text-sm text-[var(--ink-muted)] max-w-[340px]">{{ $svc->description ?: '—' }}</td>
                            <td class="tabular-nums whitespace-nowrap">
                                {{ $svc->estimated_price !== null ? '₱'.number_format((float) $svc->estimated_price, 2) : 'Upon diagnosis' }}
                            </td>
                            <td>
                                <span class="chip {{ $svc->is_active ? 'rd' : 'dc' }}">{{ $svc->is_active ? 'Active' : 'Hidden' }}</span>
                            </td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-1.5 whitespace-nowrap">
                                    <button type="button" class="sb" @click="openEdit(@js($svc))">Edit</button>
                                    <form action="{{ route('services.destroy', $svc) }}" method="POST" class="m-0 inline" onsubmit="return confirm('Delete service {{ addslashes($svc->name) }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="sb text-[#9A2A14]">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 hint">No services match your filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ADD SERVICE DIALOG --}}
    <dialog x-modal="addModal"
            @close="addModal = false"
            closedby="any"
            aria-labelledby="add-service-title"
            class="shop-dialog border-t-4 border-t-[#F5A623]">
        <form action="{{ route('services.store') }}" method="POST" class="p-6 flex flex-col gap-3.5">
            @csrf
            <h2 id="add-service-title" class="hd text-2xl m-0">Add repair service</h2>
            <div class="fld">
                <label for="svc-name">Service name</label>
                <input id="svc-name" name="name" type="text" class="input-box" placeholder="e.g. Camera Lens Replacement" required>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="svc-cat">Category</label>
                    <select id="svc-cat" name="category" class="input-box" required>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="fld">
                    <label for="svc-price">Starting price in ₱ (optional)</label>
                    <input id="svc-price" name="estimated_price" type="number" step="0.01" min="0" class="input-box" placeholder="Leave blank for diagnosis">
                </div>
            </div>
            <div class="fld">
                <label for="svc-desc">Short description</label>
                <input id="svc-desc" name="description" type="text" class="input-box" placeholder="Brief description shown under the service name on the landing page">
            </div>
            <div class="flex flex-wrap gap-4 pt-1">
                <label class="flex items-center gap-2 text-sm font-semibold cursor-pointer">
                    <input type="checkbox" name="is_popular" value="1" class="w-4 h-4 accent-[#C77700]">
                    Feature in Popular tab
                </label>
                <label class="flex items-center gap-2 text-sm font-semibold cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" class="w-4 h-4 accent-[#C77700]" checked>
                    Active on landing page
                </label>
            </div>
            <div class="flex justify-end gap-2.5 pt-2">
                <button type="button" class="btn btn-q" @click="addModal = false">Cancel</button>
                <button type="submit" class="btn btn-p">Save service</button>
            </div>
        </form>
    </dialog>

    {{-- EDIT SERVICE DIALOG --}}
    <dialog x-modal="editModal"
            @close="editModal = false"
            closedby="any"
            aria-labelledby="edit-service-title"
            class="shop-dialog border-t-4 border-t-[#F5A623]">
        <form :action="'{{ url('/services') }}/' + editService.id" method="POST" class="p-6 flex flex-col gap-3.5">
            @csrf
            @method('PATCH')
            <h2 id="edit-service-title" class="hd text-2xl m-0">Edit repair service</h2>
            <div class="fld">
                <label for="esvc-name">Service name</label>
                <input id="esvc-name" name="name" type="text" class="input-box" x-model="editService.name" required>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="esvc-cat">Category</label>
                    <select id="esvc-cat" name="category" class="input-box" x-model="editService.category" required>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="fld">
                    <label for="esvc-price">Starting price in ₱ (optional)</label>
                    <input id="esvc-price" name="estimated_price" type="number" step="0.01" min="0" class="input-box" x-model="editService.estimated_price" placeholder="Leave blank for diagnosis">
                </div>
            </div>
            <div class="fld">
                <label for="esvc-desc">Short description</label>
                <input id="esvc-desc" name="description" type="text" class="input-box" x-model="editService.description">
            </div>
            <div class="flex flex-wrap gap-4 pt-1">
                <label class="flex items-center gap-2 text-sm font-semibold cursor-pointer">
                    <input type="checkbox" name="is_popular" value="1" class="w-4 h-4 accent-[#C77700]" x-model="editService.is_popular">
                    Feature in Popular tab
                </label>
                <label class="flex items-center gap-2 text-sm font-semibold cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" class="w-4 h-4 accent-[#C77700]" x-model="editService.is_active">
                    Active on landing page
                </label>
            </div>
            <div class="flex justify-end gap-2.5 pt-2">
                <button type="button" class="btn btn-q" @click="editModal = false">Cancel</button>
                <button type="submit" class="btn btn-p">Save changes</button>
            </div>
        </form>
    </dialog>
</main>
@endsection
