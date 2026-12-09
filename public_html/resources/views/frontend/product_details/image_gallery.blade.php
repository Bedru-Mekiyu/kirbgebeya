<div class="sticky-top z-3 row gutters-10 kg-pd-gallery">
    @php
        $photos = [];
    @endphp
    @if ($detailedProduct->photos != null)
        @php
            $photos = explode(',', $detailedProduct->photos);
        @endphp
    @endif
    <!-- Gallery Images -->
    <div class="col-12">
        <div class="aiz-carousel product-gallery arrow-inactive-transparent arrow-lg-none"
            data-nav-for='.product-gallery-thumb' data-fade='true' data-auto-height='false' data-arrows='true'>
            @if ($detailedProduct->digital == 0)
                @foreach ($detailedProduct->stocks as $key => $stock)
                    @if ($stock->image != null)
                        <div class="carousel-box img-zoom rounded-0">
                            <img class="img-fluid h-auto lazyload mx-auto"
                                src="{{ static_asset('assets/img/placeholder.jpg') }}"
                                data-src="{{ uploaded_asset($stock->image) }}"
                                onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder.jpg') }}';">
                        </div>
                    @endif
                @endforeach
            @endif

            @foreach ($photos as $key => $photo)
                <div class="carousel-box img-zoom rounded-0">
                    <img class="img-fluid h-auto lazyload mx-auto"
                        src="{{ static_asset('assets/img/placeholder.jpg') }}" data-src="{{ uploaded_asset($photo) }}"
                        onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder.jpg') }}';">
                </div>
            @endforeach

        </div>
    </div>
    <!-- Thumbnail Images -->
    <div class="col-12 mt-3 d-none d-lg-block">
        <div class="aiz-carousel half-outside-arrow product-gallery-thumb" data-items='7' data-nav-for='.product-gallery'
            data-focus-select='true' data-arrows='true' data-vertical='false' data-auto-height='true'>

            @if ($detailedProduct->digital == 0)
                @foreach ($detailedProduct->stocks as $key => $stock)
                    @if ($stock->image != null)
                        <div class="carousel-box c-pointer rounded-0" data-variation="{{ $stock->variant }}">
                            <img class="lazyload mw-100 size-60px mx-auto border p-1"
                                src="{{ static_asset('assets/img/placeholder.jpg') }}"
                                data-src="{{ uploaded_asset($stock->image) }}"
                                onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder.jpg') }}';">
                        </div>
                    @endif
                @endforeach
            @endif

            @foreach ($photos as $key => $photo)
                <div class="carousel-box c-pointer rounded-0">
                    <img class="lazyload mw-100 size-60px mx-auto border p-1"
                        src="{{ static_asset('assets/img/placeholder.jpg') }}" data-src="{{ uploaded_asset($photo) }}"
                        onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder.jpg') }}';">
                </div>
            @endforeach

        </div>
    </div>


</div>

<style>
    /* Same frame for every product: a square main image (photo fills it, centre-cropped,
       like the product cards) and square thumbnails, so the page never jumps between products. */
    .kg-pd-gallery .product-gallery .carousel-box {
        aspect-ratio: 1 / 1; overflow: hidden;
        border: 1px solid #e0e0e0; border-radius: 8px; background: #f6f6f7;
    }
    .kg-pd-gallery .product-gallery .carousel-box img {
        display: block; width: 100% !important; height: 100% !important; max-width: none;
        object-fit: cover; object-position: center;
    }
    .kg-pd-gallery .product-gallery-thumb .carousel-box img {
        width: 100%; max-width: 64px; height: auto; aspect-ratio: 1 / 1; padding: 0 !important;
        object-fit: cover; border-radius: 6px; border: 1.5px solid #e0e0e0 !important;
    }
    .kg-pd-gallery .product-gallery-thumb .slick-current img { border-color: var(--primary) !important; }
</style>
<style>
    /* Keep the photo compact: about as tall as the product details beside it on desktop,
       and no wider than 320px on phones. */
    .kg-pd-gallery .product-gallery { max-width: 460px; margin-left: auto; margin-right: auto; }
    @media (max-width: 991px) { .kg-pd-gallery .product-gallery { max-width: 320px; } }
</style>
