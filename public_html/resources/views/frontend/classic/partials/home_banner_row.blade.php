{{--
    A row of promo banners from the admin (Website Setup > Home Page > Home Banner N).
    Params: $banner_items  [['src' => ..., 'link' => ...], ...]  (from get_valid_home_banners)
            $banner_label  accessible name for the row
    Banners are always shown whole (never cropped). Two or three sit side by side (phones scroll sideways);
    a single banner gets a text panel naming where it leads, instead of being stretched across the page.
--}}
@if (!empty($banner_items))
    @php $kg_single = count($banner_items) === 1; @endphp
    <section class="kg-banner-row mb-2 mb-md-3 mt-2 mt-md-3" aria-label="{{ $banner_label }}">
        <div class="container">
            <div class="{{ $kg_single ? '' : 'kg-banner-track kg-banner-track--' . min(count($banner_items), 3) }}">
                @foreach ($banner_items as $banner_item)
                    @php
                        // A banner with no destination opens all products rather than reloading the home page.
                        $kg_banner_link = in_array($banner_item['link'], ['', null, '/'], true) ? route('search') : $banner_item['link'];
                        $kg_banner_slug = \App\Services\HomeBannerLayout::categorySlug($kg_banner_link);
                        $kg_banner_topic = $banner_label;
                        if ($kg_banner_slug) {
                            $kg_banner_category = \Illuminate\Support\Facades\Cache::remember(
                                'home_banner_category_' . md5($kg_banner_slug), 300,
                                fn () => \App\Models\Category::where('slug', $kg_banner_slug)->first() ?? false
                            );
                            $kg_banner_topic = $kg_banner_category ? $kg_banner_category->getTranslation('name') : $banner_label;
                        }
                    @endphp
                    @if ($kg_single)
                        <a href="{{ $kg_banner_link }}" class="kg-feature">
                            <span class="kg-banner" style="--kg-bg: url('{{ $banner_item['src'] }}')">
                                <img src="{{ $banner_item['src'] }}" alt="" loading="lazy" decoding="async"
                                    onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder-rect.jpg') }}';">
                            </span>
                            <span class="kg-feature-text">
                                <span class="kg-feature-title">{{ $kg_banner_topic }}</span>
                                <span class="kg-feature-cta">{{ translate('Shop now') }} <i class="las la-arrow-right" aria-hidden="true"></i></span>
                            </span>
                        </a>
                    @else
                        <a href="{{ $kg_banner_link }}" class="kg-banner" style="--kg-bg: url('{{ $banner_item['src'] }}')">
                            <img src="{{ $banner_item['src'] }}" alt="{{ config('app.name') }}: {{ $kg_banner_topic }}" loading="lazy" decoding="async"
                                onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder-rect.jpg') }}';">
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    </section>
@endif
