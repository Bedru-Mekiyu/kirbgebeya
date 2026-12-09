{{--
    A row of promo banners from the admin (Website Setup > Home Page > Home Banner N).
    Params: $banner_items  [['src' => ..., 'link' => ...], ...]  (from get_valid_home_banners)
            $banner_label  accessible name for the row
    Every banner sits in the same 2:1 frame and is shown whole (never cropped); spare space is
    filled with a soft blurred copy of the same banner. Desktop shows them side by side; phones scroll sideways.
--}}
@if (!empty($banner_items))
    <section class="kg-banner-row mb-2 mb-md-3 mt-2 mt-md-3" aria-label="{{ $banner_label }}">
        <div class="container">
            <div class="kg-banner-track kg-banner-track--{{ min(count($banner_items), 3) }}">
                @foreach ($banner_items as $banner_item)
                    @php $kg_banner_link = $banner_item['link'] ?: route('home'); @endphp
                    <a href="{{ $kg_banner_link }}" class="kg-banner" style="--kg-bg: url('{{ $banner_item['src'] }}')">
                        <img src="{{ static_asset('assets/img/placeholder-rect.jpg') }}" data-src="{{ $banner_item['src'] }}"
                            alt="{{ env('APP_NAME') }} {{ translate('promo') }}" class="lazyload"
                            onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder-rect.jpg') }}';">
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
