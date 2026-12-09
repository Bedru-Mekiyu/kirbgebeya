{{--
    Brand panel for the customer auth pages (desktop only).
    Params:
      $panel_image_setting  business setting holding an admin-chosen image (e.g. customer_login_page_image)
      $panel_title          large line
      $panel_sub            supporting line
    With no admin image, shows a mosaic of real product photos on the brand colour.
--}}
@php
    $kg_panel_image = get_setting($panel_image_setting);
    $kg_mosaic = $kg_panel_image ? collect() : \Illuminate\Support\Facades\Cache::remember('login_mosaic_products_v1', 3600, function () {
        return filter_products(\App\Models\Product::with('thumbnail')->whereNotNull('thumbnail_img'))
            ->orderBy('num_of_sale', 'desc')->orderBy('id', 'desc')->limit(6)->get();
    });
@endphp
@if ($kg_panel_image)
    <aside class="kg-auth-panel kg-auth-panel--image" aria-hidden="true">
        <img src="{{ uploaded_asset($kg_panel_image) }}" alt="">
    </aside>
@else
    <aside class="kg-auth-panel">
        @if ($kg_mosaic->count() >= 3)
            <div class="kg-mosaic" aria-hidden="true">
                @foreach ($kg_mosaic->take($kg_mosaic->count() >= 6 ? 6 : 3) as $mp)
                    <figure><img src="{{ get_image($mp->thumbnail) }}" alt="" loading="lazy"
                            onerror="this.parentNode.style.visibility='hidden'"></figure>
                @endforeach
            </div>
        @endif
        <p class="kg-auth-tagline">{{ $panel_title }}</p>
        <p class="kg-auth-sub">{{ $panel_sub }}</p>
    </aside>
@endif
