@extends('frontend.layouts.app')

@section('content')
    <style>
        @media (max-width: 767px){
            #flash_deal .flash-deals-baner{
                height: 203px !important;
            }
        }
    </style>
    @php $lang = get_system_language()->code;  @endphp
    <style>
        /* Hero banner: full image visible (no cropping), rounded card look */
        .kg-hero { padding-top: 16px; }
        .kg-hero .home-slider { width: 100%; }
        .kg-hero .kg-hero-frame {
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
            background: var(--primary);
        }
        /* Every slide gets the same 2:1 frame (most slider images are ~2:1). The whole image is
           shown (contain, never cropped); any leftover space is filled with a blurred copy of it. */
        .kg-hero .kg-hero-slide {
            display: block;
            position: relative;
            overflow: hidden;
            aspect-ratio: 2 / 1;
        }
        .kg-hero .kg-hero-slide::before {
            content: "";
            position: absolute;
            inset: -20px;
            background: var(--kg-bg) center / cover no-repeat;
            filter: blur(18px) brightness(.9);
        }
        .kg-hero .kg-hero-img {
            position: relative;
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
            transition: transform .4s ease;
        }
        .kg-hero a:hover .kg-hero-img { transform: scale(1.01); }
        @media (max-width: 767px) {
            .kg-hero { padding-top: 8px; }
            .kg-hero .kg-hero-frame { border-radius: 10px; }
        }

        /* Home product cards (like zemengebeya.et): 6 per row on desktop, square image filling the
           card's width, compact text below, 15px gap. Scoped to the home product sections only. */
        .kg-home-products .aiz-carousel .slick-list { margin: 0 -7.5px; width: calc(100% + 15px); }
        /* Slick rounds slide widths UP to whole pixels, so the last card can poke past the edge when
           the list width isn't divisible by the visible card count: round the list down to a multiple. */
        @media (min-width: 1200px)                           { .kg-home-products .aiz-carousel .slick-list { width: round(down, calc(100% + 15px), 6px); } }
        @media (min-width: 992px) and (max-width: 1199.98px) { .kg-home-products .aiz-carousel .slick-list { width: round(down, calc(100% + 15px), 5px); } }
        @media (min-width: 768px) and (max-width: 991.98px)  { .kg-home-products .aiz-carousel .slick-list { width: round(down, calc(100% + 15px), 4px); } }
        @media (min-width: 576px) and (max-width: 767.98px)  { .kg-home-products .aiz-carousel .slick-list { width: round(down, calc(100% + 15px), 3px); } }
        @media (max-width: 575.98px)                         { .kg-home-products .aiz-carousel .slick-list { width: round(down, calc(100% + 15px), 2px); } }
        /* Recommended For You grid: same cards and counts as the carousels */
        .kg-product-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 15px;
            padding: 10px 0;
        }
        @media (max-width: 1199.98px) { .kg-product-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
        @media (max-width: 991.98px)  { .kg-product-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        @media (max-width: 767.98px)  { .kg-product-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; } }
        @media (max-width: 575.98px)  { .kg-product-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .kg-home-products .aiz-carousel .slick-track { display: flex; }
        .kg-home-products .aiz-carousel .slick-slide { height: auto; }
        .kg-home-products .aiz-carousel .slick-slide > div { height: 100%; }
        .kg-home-products .aiz-carousel .carousel-box {
            height: 100%;
            padding: 10px 7.5px !important;
            border: 0 !important;
        }
        .kg-home-products .carousel-box.hov-animate-outline::before,
        .kg-home-products .carousel-box.hov-animate-outline::after { display: none !important; }
        .kg-home-products .carousel-box > .px-3 { height: 100%; padding: 0 !important; }
        .kg-home-products .aiz-card-box {
            height: 100% !important;
            padding: 0 !important;
            overflow: hidden;
            border: 1px solid #e6e6e6;
            border-radius: 8px;
            background: #fff;
            transition: border-color .2s ease, box-shadow .2s ease;
        }
        .kg-home-products .aiz-card-box:hover {
            border-color: var(--primary);
            box-shadow: 0 6px 18px rgba(0, 0, 0, .08);
        }
        /* Square image box, full card width: every product image is the same size */
        .kg-home-products .aiz-card-box > .position-relative {
            height: auto !important;
            aspect-ratio: 1 / 1;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f6f6f7;
        }
        .kg-home-products .aiz-card-box > .position-relative > a {
            display: flex !important;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
        }
        .kg-home-products .aiz-card-box > .position-relative img {
            width: 100% !important;
            height: 100% !important;
            max-width: none;
            max-height: none;
            object-fit: cover !important;
            object-position: center;
            border-radius: 0;
        }
        .kg-home-products .aiz-card-box.hov-scale-img:hover img { transform: none !important; opacity: .85; }
        .kg-home-products .aiz-card-box > .p-2 {
            display: flex;
            flex-direction: column;
            padding: 8px 10px 12px !important;
        }
        /* Price row: current price first, struck-through old price to its right */
        .kg-home-products .aiz-card-box > .p-2 > .fs-14 {
            order: -1;
            flex-direction: row-reverse;
            justify-content: flex-end !important;
            align-items: baseline;
            margin: 2px 0 4px !important;
            font-size: 15px !important;
            line-height: 21px;
            white-space: nowrap;
            overflow: hidden;
        }
        .kg-home-products .aiz-card-box > .p-2 > .fs-14 del {
            font-size: 11px;
            color: #999 !important;
            margin: 0 0 0 8px !important;
        }
        .kg-home-products .aiz-card-box > .p-2 > h3 {
            text-align: left !important;
            font-size: 13px !important;
            line-height: 18px !important;
            height: 36px !important;
            margin: 0 !important;
            color: #1c1c1c;
        }
        @media (max-width: 575px) {
            .kg-home-products .aiz-card-box > .p-2 { padding: 6px 8px 10px !important; }
            .kg-home-products .aiz-card-box > .p-2 > .fs-14 { font-size: 14px !important; }
            .kg-home-products .aiz-card-box > .p-2 > h3 { font-size: 12px !important; line-height: 17px !important; height: 34px !important; }
        }

        /* Promo banner rows between product sections */
        .kg-banner-track { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 15px; }
        .kg-banner-track--2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .kg-banner {
            position: relative; display: block; overflow: hidden; border-radius: 10px;
            aspect-ratio: 2 / 1; background: #eef3f0;
        }
        .kg-banner::before { content: ""; position: absolute; inset: -16px; background: var(--kg-bg) center / cover no-repeat; filter: blur(14px) brightness(.95); }
        .kg-banner img { position: relative; display: block; width: 100%; height: 100%; object-fit: contain; transition: transform .3s ease; }
        .kg-banner:hover img { transform: scale(1.02); }
        .kg-banner:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
        @media (max-width: 767.98px) {
            /* phones: one banner and a peek of the next, swipe sideways */
            .kg-banner-track {
                display: flex; gap: 10px; overflow-x: auto; scroll-snap-type: x mandatory;
                margin: 0 -15px; padding: 0 15px; scroll-padding: 0 15px; scrollbar-width: none;
            }
            .kg-banner-track::-webkit-scrollbar { display: none; }
            .kg-banner { flex: 0 0 85%; scroll-snap-align: start; border-radius: 8px; }
        }
        @media (prefers-reduced-motion: reduce) { .kg-banner img { transition: none; } }
        /* A lone banner: whole image on the left, where it leads on the right */
        .kg-feature { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); overflow: hidden; border-radius: 10px; background: var(--primary); color: #fff; }
        .kg-feature:hover, .kg-feature:focus { color: #fff; }
        .kg-feature:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
        .kg-feature .kg-banner { border-radius: 0; }
        .kg-feature:hover img { transform: scale(1.02); }
        .kg-feature-text { display: flex; flex-direction: column; justify-content: center; align-items: flex-start; gap: 14px; padding: 24px 32px; }
        .kg-feature-title { font-size: 26px; font-weight: 700; line-height: 1.25; }
        .kg-feature-cta { display: inline-block; padding: 9px 20px; border-radius: 24px; background: #fff; color: var(--primary); font-weight: 700; }
        @media (max-width: 767.98px) {
            .kg-feature { grid-template-columns: minmax(0, 1fr); border-radius: 8px; }
            .kg-feature-text { flex-direction: row; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 12px; }
            .kg-feature-title { font-size: 14px; }
            .kg-feature-cta { padding: 6px 12px; font-size: 12px; white-space: nowrap; }
        }
        /* Category tile: keep the name readable instead of half hidden below the image */
        .kg-home-products .home-category-banner .home-category-name {
            bottom: 0; left: 0; width: 100%; z-index: 3; padding: 32px 12px 14px !important;
            background: linear-gradient(transparent, rgba(0, 0, 0, .8));
        }
    </style>
    {{-- Hero slider removed from the home page (code kept for easy restore: set $show_home_hero = true) --}}
    @php $show_home_hero = false; @endphp
    @if ($show_home_hero)
    <!-- Sliders -->
    <div class="home-banner-area kg-hero mb-3" style="">
        <div class="container">
            <div class="d-flex flex-wrap position-relative">
                <!-- Sliders (category list moved to the "All" button in the menu bar) -->
                <div class="home-slider slider-full kg-hero-frame">
                    @if (get_setting('home_slider_images', null, $lang) != null)
                        @php
                            $decoded_slider_images = json_decode(get_setting('home_slider_images', null, $lang), true);
                            $sliders = get_slider_images($decoded_slider_images);
                            $home_slider_links = json_decode(get_setting('home_slider_links', null, $lang), true) ?? [];
                            $placeholder_img = static_asset('assets/img/placeholder.jpg');
                            $valid_sliders = $sliders->filter(function ($slider) use ($placeholder_img) {
                                return get_image($slider) !== $placeholder_img;
                            });
                        @endphp
                        @if ($valid_sliders->isNotEmpty())
                            <div class="aiz-carousel dots-inside-bottom" data-autoplay="true" data-infinite="true" data-autoplay-speed="5000">
                                @foreach ($valid_sliders as $key => $slider)
                                    @php $slide_src = get_image($slider); @endphp
                                    <div class="carousel-box">
                                        <a href="{{ $home_slider_links[$key] ?? '' }}"
                                            class="kg-hero-slide" style="--kg-bg: url('{{ $slide_src }}')">
                                            <!-- Image -->
                                            <img class="kg-hero-img"
                                                src="{{ $slide_src }}"
                                                alt="{{ config('app.name') }} promo"
                                                onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder-rect.jpg') }}';">
                                        </a>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Flash Deal section removed from the home page (code kept for easy restore) --}}
    @php
        $flash_deal = null; // was: get_featured_flash_deal();
    @endphp
    @if ($flash_deal != null)
        <section class="mb-2 mb-md-3 mt-2 mt-md-3" id="flash_deal">
            <div class="container">
                <!-- Top Section -->
                <div class="d-flex flex-wrap mb-2 mb-md-3 align-items-baseline justify-content-between">
                    <!-- Title -->
                    <h3 class="fs-16 fs-md-20 fw-700 mb-2 mb-sm-0">
                        <span class="d-inline-block">{{ translate('Flash Sale') }}</span>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="24" viewBox="0 0 16 24"
                            class="ml-3">
                            <path id="Path_28795" data-name="Path 28795"
                                d="M30.953,13.695a.474.474,0,0,0-.424-.25h-4.9l3.917-7.81a.423.423,0,0,0-.028-.428.477.477,0,0,0-.4-.207H21.588a.473.473,0,0,0-.429.263L15.041,18.151a.423.423,0,0,0,.034.423.478.478,0,0,0,.4.2h4.593l-2.229,9.683a.438.438,0,0,0,.259.5.489.489,0,0,0,.571-.127L30.9,14.164a.425.425,0,0,0,.054-.469Z"
                                transform="translate(-15 -5)" fill="#fcc201" />
                        </svg>
                    </h3>
                    <!-- Links -->
                    <div>
                        <div class="text-dark d-flex align-items-center mb-0">
                            <a href="{{ route('flash-deals') }}"
                                class="fs-10 fs-md-12 fw-700 text-reset has-transition opacity-60 hov-opacity-100 hov-text-primary animate-underline-primary mr-3">{{ translate('View All Flash Sale') }}</a>
                            <span class=" border-left border-soft-light border-width-2 pl-3">
                                <a href="{{ route('flash-deal-details', $flash_deal->slug) }}"
                                    class="fs-10 fs-md-12 fw-700 text-reset has-transition opacity-60 hov-opacity-100 hov-text-primary animate-underline-primary">{{ translate('View All Products from This Flash Sale') }}</a>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Countdown for small device -->
                <div class="bg-white mb-3 d-md-none">
                    <div class="aiz-count-down-circle" end-date="{{ date('Y/m/d H:i:s', $flash_deal->end_date) }}"></div>
                </div>

                <div class="row gutters-5 gutters-md-16">
                    <!-- Flash Deals Baner & Countdown -->
                    <div class="flash-deals-baner col-xxl-4 col-lg-5 col-6 h-200px h-md-400px h-lg-475px">
                        <div class="h-100 w-100 w-xl-auto"
                            style="background-image: url('{{ uploaded_asset($flash_deal->banner) }}'); background-size: cover; background-position: center center;">
                            <div class="py-5 px-md-3 px-xl-5 d-none d-md-block">
                                <div class="bg-white">
                                    <div class="aiz-count-down-circle"
                                        end-date="{{ date('Y/m/d H:i:s', $flash_deal->end_date) }}"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Flash Deals Products -->
                    <div class="col-xxl-8 col-lg-7 col-6">
                        @php
                            $flash_deal_products = get_flash_deal_products($flash_deal->id);
                        @endphp
                        <div class="aiz-carousel border-top @if (count($flash_deal_products) > 8) border-right @endif arrow-inactive-none arrow-x-0"
                            data-rows="2" data-items="5" data-xxl-items="5" data-xl-items="3.5" data-lg-items="3" data-md-items="2"
                            data-sm-items="2.5" data-xs-items="1.7" data-arrows="true" data-dots="false">
                            @foreach ($flash_deal_products as $key => $flash_deal_product)
                                <div class="carousel-box border-left border-bottom">
                                    @if ($flash_deal_product->product != null && $flash_deal_product->product->published != 0)
                                        @php
                                            $product_url = route('product', $flash_deal_product->product->slug);
                                            if ($flash_deal_product->product->auction_product == 1) {
                                                $product_url = route('auction-product', $flash_deal_product->product->slug);
                                            }
                                        @endphp
                                        <div
                                            class="h-100px h-md-200px h-lg-auto flash-deal-item position-relative text-center has-transition hov-shadow-out z-1">
                                            <a href="{{ $product_url }}"
                                                class="d-block py-md-3 overflow-hidden hov-scale-img"
                                                title="{{ $flash_deal_product->product->getTranslation('name') }}">
                                                <!-- Image -->
                                                <img src="{{ get_image($flash_deal_product->product->thumbnail) }}"
                                                    class="lazyload h-60px h-md-100px h-lg-140px mw-100 mx-auto has-transition"
                                                    alt="{{ $flash_deal_product->product->getTranslation('name') }}"
                                                    onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder.jpg') }}';">
                                                <!-- Price -->
                                                <div
                                                    class="fs-10 fs-md-14 mt-md-3 text-center h-md-48px has-transition overflow-hidden pt-md-4 flash-deal-price lh-1-5">
                                                    <span
                                                        class="d-block text-primary fw-700">{{ home_discounted_base_price($flash_deal_product->product) }}</span>
                                                    @if (home_base_price($flash_deal_product->product) != home_discounted_base_price($flash_deal_product->product))
                                                        <del
                                                            class="d-block fw-400 text-secondary">{{ home_base_price($flash_deal_product->product) }}</del>
                                                    @endif
                                                </div>
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif
    
    <!-- Featured Categories -->
    {{-- Featured Categories removed from the home page (code kept for easy restore: set $show_featured_categories = true) --}}
    @php $show_featured_categories = false; @endphp
    @if ($show_featured_categories && count($featured_categories) > 0)
        <section class="mb-2 mb-md-3 mt-2 mt-md-3">
            <div class="container">
                <div class="bg-white">
                    <!-- Top Section -->
                    <div class="d-flex mb-2 mb-md-3 align-items-baseline justify-content-between">
                        <!-- Title -->
                        <h3 class="fs-16 fs-md-20 fw-700 mb-2 mb-sm-0">
                            <span class="">{{ translate('Featured Categories') }}</span>
                        </h3>
                        <!-- Links -->
                        <div class="d-flex">
                            <a class="text-blue fs-10 fs-md-12 fw-700 hov-text-primary animate-underline-primary"
                                href="{{ route('categories.all') }}">{{ translate('View All Categories') }}</a>
                        </div>
                    </div>
                </div>
                <!-- Categories -->
                <div class="bg-white px-3">
                    <div class="row border-top border-right">
                        @foreach ($featured_categories->take(6) as $key => $category)
                        @php
                            $category_name = $category->getTranslation('name');
                        @endphp
                            <div class="col-xl-4 col-md-6 border-left border-bottom py-3 py-md-2rem">
                                <div class="d-sm-flex text-center text-sm-left">
                                    <div class="mb-3">
                                        <img src="{{ get_image($category->bannerImage ?? null) }}"
                                            class="lazyload w-150px h-auto mx-auto has-transition"
                                            alt="{{ $category->getTranslation('name') }}"
                                            onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder.jpg') }}';">
                                    </div>
                                    <div class="px-2 px-lg-4">
                                        <h6 class="text-dark mb-0 text-truncate-2">
                                            <a class="text-reset fw-700 fs-14 hov-text-primary"
                                                href="{{ route('products.category', $category->slug) }}"
                                                title="{{ $category_name }}">
                                                {{ $category_name }}
                                            </a>
                                        </h6>
                                        @foreach ($category->childrenCategories->take(5) as $key => $child_category)
                                            <p class="mb-0 mt-3">
                                                <a href="{{ route('products.category', $child_category->slug) }}" class="fs-13 fw-300 text-reset hov-text-primary animate-underline-primary">
                                                    {{ $child_category->getTranslation('name') }}
                                                </a>
                                            </p>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    @endif

    @include('frontend.classic.partials.category_shortcuts')

    {{-- Product sections are rendered first, so banners are only placed between the ones that show something. --}}
    @php
        $theme = 'frontend.classic.partials.';
        $home_banner_rows = [];
        foreach ([1 => 'Offers', 2 => 'More offers', 3 => 'More offers'] as $number => $label) {
            $items = get_valid_home_banners(get_setting("home_banner{$number}_images", null, $lang), get_setting("home_banner{$number}_links", null, $lang));
            if ($items) {
                $home_banner_rows[] = ['label' => translate($label), 'items' => $items];
            }
        }

        $category_rows = [];
        foreach (get_category(json_decode(get_setting('home_categories') ?? '[]', true) ?: []) as $category) {
            if (count($category_products[$category->id] ?? []) > 0) {
                $category_rows[$category->id] = $category->slug;
            }
        }

        // The five product containers are always in the page; $present lists the sections with something to show.
        $contents = array_map('trim', [
            'featured' => view($theme . 'featured_products_section')->render(),
            'best_selling' => view($theme . 'best_selling_section', compact('best_selling_products'))->render(),
            'newest' => view($theme . 'newest_products_section', compact('newest_products'))->render(),
            'recommended' => view($theme . 'recommended_products_section', compact('recommended_products'))->render(),
            'auction' => addon_is_activated('auction') ? view('auction.frontend.classic.auction_products_section', compact('lang'))->render() : '',
            'coupons' => view($theme . 'home_coupons')->render(),
            'categories' => '',
            'classified' => view($theme . 'home_classified', compact('lang'))->render(),
            'sellers' => view($theme . 'home_top_sellers')->render(),
            'brands' => view($theme . 'home_top_brands')->render(),
        ]);
        // Each category row counts on its own, so banners can also sit between two rows.
        $present = [];
        foreach ($contents as $key => $content) {
            if ($key === 'categories') {
                foreach (array_keys($category_rows) as $category_id) {
                    $present[] = 'category:' . $category_id;
                }
            } elseif ($content !== '' && $key !== 'coupons') { // the coupon band is a promo itself
                $present[] = $key;
            }
        }

        $banner_plan = \App\Services\HomeBannerLayout::plan($home_banner_rows, $present, $category_rows);
        if ($category_rows) {
            $contents['categories'] = view($theme . 'home_categories_section', [
                'category_products' => $category_products,
                'category_banners' => $banner_plan['categories'],
                'banners_after' => $banner_plan['after'],
            ])->render();
        }

        $containers = ['featured' => 'section_featured', 'best_selling' => 'section_best_selling', 'newest' => 'section_newest',
            'recommended' => 'section_recommended', 'categories' => 'section_home_categories'];
        foreach ($containers as $key => $id) {
            $spacing = $key === 'categories' ? ' mb-2 mb-md-3 mt-2 mt-md-3' : '';
            $contents[$key] = '<div id="' . $id . '" class="kg-home-products' . $spacing . '">' . $contents[$key] . '</div>';
        }
    @endphp

    @foreach (array_merge([\App\Services\HomeBannerLayout::TOP => ''], $contents) as $key => $html)
        {!! $html !!}
        @foreach ($banner_plan['after'][$key] ?? [] as $row)
            @include('frontend.classic.partials.home_banner_row', ['banner_items' => $row['items'], 'banner_label' => $row['label']])
        @endforeach
    @endforeach

@endsection

