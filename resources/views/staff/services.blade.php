@extends('layouts.staff')
@section('title', 'Services')
@section('crumb', 'Services')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          addModal: false,
          editModal: false,
          deleteModal: false,
          deleteUrl: null,
          deleteName: '',
          editService: {
              updateUrl: null,
              name: '',
              category: 'Repair',
              description: '',
              estimated_price: '',
              price_max: '',
              turnaround_text: '',
              is_popular: false,
              is_active: true
          },
          openEdit(svc, updateUrl) {
              this.editService = {
                  updateUrl,
                  name: svc.name || '',
                  category: svc.category || 'Repair',
                  description: svc.description || '',
                  estimated_price: svc.estimated_price !== null && svc.estimated_price !== undefined ? svc.estimated_price : '',
                  price_max: svc.price_max !== null && svc.price_max !== undefined ? svc.price_max : '',
                  turnaround_text: svc.turnaround_text || '',
                  is_popular: Boolean(svc.is_popular),
                  is_active: Boolean(svc.is_active)
              };
              this.editModal = true;
          },
          openDelete(url, name) {
              this.deleteUrl = url;
              this.deleteName = name;
              this.deleteModal = true;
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
        <div role="alert" class="px-4 py-3 rounded-lg bg-[var(--status-danger-bg)] border border-[#9A2A14] text-[var(--status-danger-fg)] text-sm font-semibold">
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
            <span class="hd text-3xl leading-none block text-[var(--status-success-fg)] tabular-nums">{{ $activeCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Active on landing page</span>
            <span class="hint text-xs">Visible to customers</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block text-[var(--link-amber)] tabular-nums">{{ $popularCount }}</span>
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
                        <th scope="col">Price Guidance</th>
                        <th scope="col">Turnaround</th>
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
                                {{ $svc->priceLabel() }}
                            </td>
                            <td class="text-sm text-[var(--ink-muted)] whitespace-nowrap">
                                {{ $svc->turnaround_text ?: '—' }}
                            </td>
                            <td>
                                <span class="chip {{ $svc->is_active ? 'rd' : 'dc' }}">{{ $svc->is_active ? 'Active' : 'Hidden' }}</span>
                            </td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-1.5 whitespace-nowrap">
                                    <x-icon-button icon="pencil" label="Edit {{ $svc->name }}" tip="Edit"
                                                   x-on:click="openEdit({{ Js::from($svc) }}, {{ Js::from(route('services.update', $svc)) }})" />
                                    <x-icon-button icon="trash-2" label="Delete {{ $svc->name }}" tip="Delete" danger
                                                   x-on:click="openDelete({{ Js::from(route('services.destroy', $svc)) }}, {{ Js::from($svc->name) }})" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 hint">No services match your filter.</td>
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
            <x-service-fields :categories="$categories" prefix="svc" />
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
        <form :action="editService.updateUrl" method="POST" class="p-6 flex flex-col gap-3.5">
            @csrf
            @method('PATCH')
            <h2 id="edit-service-title" class="hd text-2xl m-0">Edit repair service</h2>
            <x-service-fields :categories="$categories" prefix="esvc" :editing="true" />
            <div class="flex justify-end gap-2.5 pt-2">
                <button type="button" class="btn btn-q" @click="editModal = false">Cancel</button>
                <button type="submit" class="btn btn-p">Save changes</button>
            </div>
        </form>
    </dialog>

    {{-- DELETE SERVICE CONFIRMATION --}}
    <dialog x-modal="deleteModal"
            @close="deleteModal = false"
            closedby="any"
            aria-labelledby="delete-service-title"
            aria-describedby="delete-service-text"
            class="shop-dialog border-t-4 border-t-[#9A2A14]">
        <div class="p-6 flex flex-col gap-4">
            <h2 id="delete-service-title" class="hd text-xl leading-tight m-0 text-[var(--status-danger-fg)]">Delete service</h2>
            <p id="delete-service-text" class="m-0 text-sm leading-relaxed">
                Delete <strong x-text="deleteName"></strong> from the services catalog? It will no longer appear on the public site or inquiry form.
            </p>
            <form :action="deleteUrl" method="POST" class="m-0 flex gap-2.5 justify-end pt-1">
                @csrf
                @method('DELETE')
                <button type="button" class="btn btn-q" @click="deleteModal = false">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete service</button>
            </form>
        </div>
    </dialog>
</main>
@endsection
