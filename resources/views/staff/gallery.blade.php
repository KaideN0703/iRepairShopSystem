@extends('layouts.staff')
@section('title', 'Gallery & Social Ratings')
@section('crumb', 'Gallery & Social Ratings')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          addModal: false,
          editModal: false,
          editPost: {
              id: null,
              title: '',
              tag: 'Released',
              service_name: '',
              description: '',
              customer_name: '',
              social_platform: 'Facebook',
              social_handle: '',
              social_post_url: '',
              rating: 5,
              customer_quote: '',
              posted_at_label: '',
              is_active: true
          },
          openEdit(post) {
              this.editPost = {
                  id: post.id,
                  title: post.title || '',
                  tag: post.tag || 'Released',
                  service_name: post.service_name || '',
                  description: post.description || '',
                  customer_name: post.customer_name || '',
                  social_platform: post.social_platform || 'Facebook',
                  social_handle: post.social_handle || '',
                  social_post_url: post.social_post_url || '',
                  rating: Number(post.rating || 5),
                  customer_quote: post.customer_quote || '',
                  posted_at_label: post.posted_at_label || '',
                  is_active: Boolean(post.is_active)
              };
              this.editModal = true;
          }
      }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Gallery &amp; Customer Social Media Ratings</h1>
            <p class="hint mt-1 mb-0 text-sm">Manage landing page gallery photos alongside the ratings and posts customers shared on social media.</p>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <a href="{{ route('home') }}#showcase" target="_blank" rel="noopener" class="btn btn-q">View gallery live</a>
            <button type="button" class="btn btn-p" @click="addModal = true">Add gallery post</button>
        </div>
    </header>

    @if($errors->any())
        <div role="alert" class="px-4 py-3 rounded-lg bg-[#FCE8E6] border border-[#9A2A14] text-[#9A2A14] text-sm font-semibold">
            {{ $errors->first() }}
        </div>
    @endif

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4" aria-label="Gallery items">
        @forelse($posts as $post)
            <article class="panel overflow-hidden flex flex-col">
                <div class="aspect-[4/3] bg-[#F1EFEA] relative overflow-hidden">
                    <img src="{{ $post->image_path }}" alt="{{ $post->title }}" class="w-full h-full object-cover">
                    <div class="absolute top-2.5 left-2.5 flex items-center gap-1.5">
                        <span class="chip {{ $post->is_active ? 'rd' : 'dc' }}">{{ $post->is_active ? $post->tag : 'Hidden' }}</span>
                        @if($post->social_platform)
                            <span class="px-2 py-0.5 rounded bg-[#111]/85 text-white text-[11px] font-semibold">{{ $post->social_platform }}</span>
                        @endif
                    </div>
                </div>
                <div class="p-4 flex-1 flex flex-col gap-2">
                    <div class="flex items-start justify-between gap-2">
                        <h2 class="hd text-lg m-0">{{ $post->title }}</h2>
                        <span class="text-xs font-bold text-[#8A5200] bg-[#FFF3DA] px-2 py-0.5 rounded shrink-0 tabular-nums">
                            ★ {{ $post->rating }}.0 / 5
                        </span>
                    </div>
                    @if($post->customer_quote)
                        <p class="text-sm text-[var(--ink-primary)] m-0">“{{ $post->customer_quote }}”</p>
                    @endif
                    <div class="hint text-xs mt-auto pt-2 border-t border-[var(--border-row)] flex items-center justify-between gap-2 flex-wrap">
                        <span>
                            <strong>{{ $post->customer_name ?: 'Customer' }}</strong>
                            @if($post->social_handle)
                                · {{ $post->social_handle }}
                            @endif
                        </span>
                        <span>{{ $post->posted_at_label }}</span>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" class="sb" @click="openEdit(@js($post))">Edit</button>
                        <form action="{{ route('gallery.destroy', $post) }}" method="POST" class="m-0 inline" onsubmit="return confirm('Remove this gallery post?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="sb text-[#9A2A14]">Delete</button>
                        </form>
                    </div>
                </div>
            </article>
        @empty
            <div class="panel p-6 hint col-span-full">No gallery items yet. Add one above.</div>
        @endforelse
    </section>

    {{-- ADD GALLERY POST DIALOG --}}
    <dialog x-modal="addModal"
            @close="addModal = false"
            closedby="any"
            aria-labelledby="add-gal-title"
            class="shop-dialog shop-dialog--wide border-t-4 border-t-[#F5A623]">
        <form action="{{ route('gallery.store') }}" method="POST" enctype="multipart/form-data" class="p-6 flex flex-col gap-3.5">
            @csrf
            <h2 id="add-gal-title" class="hd text-2xl m-0">Add gallery &amp; social rating post</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="gal-title">Title</label>
                    <input id="gal-title" name="title" type="text" class="input-box" placeholder="e.g. iPhone 13 OLED Swap" required>
                </div>
                <div class="fld">
                    <label for="gal-tag">Tag</label>
                    <select id="gal-tag" name="tag" class="input-box" required>
                        <option value="Released">Released</option>
                        <option value="Replace">Replace</option>
                        <option value="Repair">Repair</option>
                        <option value="Remove">Remove</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="gal-cust">Customer name</label>
                    <input id="gal-cust" name="customer_name" type="text" class="input-box" placeholder="e.g. Maria Santos" required>
                </div>
                <div class="fld">
                    <label for="gal-rating">Customer rating (1–5 stars)</label>
                    <select id="gal-rating" name="rating" class="input-box" required>
                        <option value="5">5 Stars</option>
                        <option value="4">4 Stars</option>
                        <option value="3">3 Stars</option>
                        <option value="2">2 Stars</option>
                        <option value="1">1 Star</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="gal-plat">Social media platform</label>
                    <select id="gal-plat" name="social_platform" class="input-box" required>
                        @foreach($platforms as $plat)
                            <option value="{{ $plat }}">{{ $plat }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="fld">
                    <label for="gal-handle">Social handle / source (optional)</label>
                    <input id="gal-handle" name="social_handle" type="text" class="input-box" placeholder="e.g. @mariasantos">
                </div>
            </div>
            <div class="fld">
                <label for="gal-quote">Customer social media post / comment</label>
                <textarea id="gal-quote" name="customer_quote" rows="2" class="input-box" placeholder="What the customer posted on Facebook, TikTok, or Instagram..." required></textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="gal-photo">Upload photo</label>
                    <input id="gal-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="input-box">
                </div>
                <div class="fld">
                    <label for="gal-svc">Related service (optional)</label>
                    <select id="gal-svc" name="service_name" class="input-box">
                        <option value="">None</option>
                        @foreach($services as $svc)
                            <option value="{{ $svc->name }}">{{ $svc->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="fld">
                <label for="gal-url">Link to social media post (optional)</label>
                <input id="gal-url" name="social_post_url" type="url" class="input-box" placeholder="https://facebook.com/...">
            </div>
            <div class="flex justify-end gap-2.5 pt-2">
                <button type="button" class="btn btn-q" @click="addModal = false">Cancel</button>
                <button type="submit" class="btn btn-p">Publish to gallery</button>
            </div>
        </form>
    </dialog>

    {{-- EDIT GALLERY POST DIALOG --}}
    <dialog x-modal="editModal"
            @close="editModal = false"
            closedby="any"
            aria-labelledby="edit-gal-title"
            class="shop-dialog shop-dialog--wide border-t-4 border-t-[#F5A623]">
        <form :action="'{{ url('/gallery') }}/' + editPost.id" method="POST" enctype="multipart/form-data" class="p-6 flex flex-col gap-3.5">
            @csrf
            @method('PATCH')
            <h2 id="edit-gal-title" class="hd text-2xl m-0">Edit gallery &amp; social rating post</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="egal-title">Title</label>
                    <input id="egal-title" name="title" type="text" class="input-box" x-model="editPost.title" required>
                </div>
                <div class="fld">
                    <label for="egal-tag">Tag</label>
                    <select id="egal-tag" name="tag" class="input-box" x-model="editPost.tag" required>
                        <option value="Released">Released</option>
                        <option value="Replace">Replace</option>
                        <option value="Repair">Repair</option>
                        <option value="Remove">Remove</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="egal-cust">Customer name</label>
                    <input id="egal-cust" name="customer_name" type="text" class="input-box" x-model="editPost.customer_name" required>
                </div>
                <div class="fld">
                    <label for="egal-rating">Customer rating (1–5 stars)</label>
                    <select id="egal-rating" name="rating" class="input-box" x-model="editPost.rating" required>
                        <option value="5">5 Stars</option>
                        <option value="4">4 Stars</option>
                        <option value="3">3 Stars</option>
                        <option value="2">2 Stars</option>
                        <option value="1">1 Star</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="egal-plat">Social media platform</label>
                    <select id="egal-plat" name="social_platform" class="input-box" x-model="editPost.social_platform" required>
                        @foreach($platforms as $plat)
                            <option value="{{ $plat }}">{{ $plat }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="fld">
                    <label for="egal-handle">Social handle / source (optional)</label>
                    <input id="egal-handle" name="social_handle" type="text" class="input-box" x-model="editPost.social_handle">
                </div>
            </div>
            <div class="fld">
                <label for="egal-quote">Customer social media post / comment</label>
                <textarea id="egal-quote" name="customer_quote" rows="2" class="input-box" x-model="editPost.customer_quote" required></textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="fld">
                    <label for="egal-photo">Replace photo (optional)</label>
                    <input id="egal-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="input-box">
                </div>
                <div class="fld">
                    <label for="egal-url">Link to social media post (optional)</label>
                    <input id="egal-url" name="social_post_url" type="url" class="input-box" x-model="editPost.social_post_url">
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm font-semibold cursor-pointer">
                <input type="checkbox" name="is_active" value="1" class="w-4 h-4 accent-[#C77700]" x-model="editPost.is_active">
                Visible in landing page gallery
            </label>
            <div class="flex justify-end gap-2.5 pt-2">
                <button type="button" class="btn btn-q" @click="editModal = false">Cancel</button>
                <button type="submit" class="btn btn-p">Save changes</button>
            </div>
        </form>
    </dialog>
</main>
@endsection
