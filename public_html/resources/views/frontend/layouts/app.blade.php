<!DOCTYPE html>

@php
    $rtl = get_session_language()->rtl;
@endphp

@if ($rtl == 1)
    <html dir="rtl" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@else
    <html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@endif

<head>

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-url" content="{{ getBaseURL() }}">
    <meta name="file-base-url" content="{{ getFileBaseURL() }}">

    <title>@yield('meta_title', get_setting('website_name') . (get_setting('site_motto') ? ' | ' . get_setting('site_motto') : ''))</title>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="canonical" href="{{ url()->current() }}{{ (int) request()->query('page') > 1 ? '?page=' . (int) request()->query('page') : '' }}">
    <meta name="robots" content="index, follow">
    <meta name="description" content="@yield('meta_description', get_setting('meta_description'))" />
    <meta name="keywords" content="@yield('meta_keywords', get_setting('meta_keywords'))">

    @yield('meta')

    @if (!isset($detailedProduct) && !isset($customer_product) && !isset($shop) && !isset($page) && !isset($blog))
        @php
            $meta_image = uploaded_asset(get_setting('meta_image'));
        @endphp
        <!-- Schema.org markup for Google+ -->
        <meta itemprop="name" content="{{ get_setting('meta_title') }}">
        <meta itemprop="description" content="{{ get_setting('meta_description') }}">
        <meta itemprop="image" content="{{ $meta_image }}">

        <!-- Twitter Card data -->
        <meta name="twitter:card" content="product">
        <meta name="twitter:site" content="@publisher_handle">
        <meta name="twitter:title" content="{{ get_setting('meta_title') }}">
        <meta name="twitter:description" content="{{ get_setting('meta_description') }}">
        <meta name="twitter:creator" content="@author_handle">
        <meta name="twitter:image" content="{{ $meta_image }}">

        <!-- Open Graph data -->
        <meta property="og:title" content="{{ get_setting('meta_title') }}" />
        <meta property="og:type" content="website" />
        <meta property="og:url" content="{{ route('home') }}" />
        <meta property="og:image" content="{{ $meta_image }}" />
        <meta property="og:description" content="{{ get_setting('meta_description') }}" />
        <meta property="og:site_name" content="{{ config('app.name') }}" />
        <meta property="fb:app_id" content="{{ config('services.facebook_pixel.id') }}">
    @endif

    <!-- Favicon -->
    @php
        $site_icon = uploaded_asset(get_setting('site_icon'));
    @endphp
    <link rel="icon" href="{{ $site_icon }}">
    <link rel="apple-touch-icon" href="{{ $site_icon }}">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap" rel="stylesheet">

    <!-- CSS Files -->
    <link rel="stylesheet" href="{{ static_asset('assets/css/vendors.css') }}">
    @if ($rtl == 1)
        <link rel="stylesheet" href="{{ static_asset('assets/css/bootstrap-rtl.min.css') }}">
    @endif
    <link rel="stylesheet" href="{{ static_asset('assets/css/aiz-core.css?v=') }}{{ @filemtime(public_path('assets/css/aiz-core.css')) ?: '1' }}">
    <link rel="stylesheet" href="{{ static_asset('assets/css/custom-style.css') }}?v={{ @filemtime(base_path('public/assets/css/custom-style.css')) }}">


    <script>
        var AIZ = AIZ || {};
        AIZ.local = {
            nothing_selected: '{!! translate('Nothing selected', null, true) !!}',
            nothing_found: '{!! translate('Nothing found', null, true) !!}',
            choose_file: '{{ translate('Choose file') }}',
            file_selected: '{{ translate('File selected') }}',
            files_selected: '{{ translate('Files selected') }}',
            add_more_files: '{{ translate('Add more files') }}',
            adding_more_files: '{{ translate('Adding more files') }}',
            drop_files_here_paste_or: '{{ translate('Drop files here, paste or') }}',
            browse: '{{ translate('Browse') }}',
            upload_complete: '{{ translate('Upload complete') }}',
            upload_paused: '{{ translate('Upload paused') }}',
            resume_upload: '{{ translate('Resume upload') }}',
            pause_upload: '{{ translate('Pause upload') }}',
            retry_upload: '{{ translate('Retry upload') }}',
            cancel_upload: '{{ translate('Cancel upload') }}',
            uploading: '{{ translate('Uploading') }}',
            processing: '{{ translate('Processing') }}',
            complete: '{{ translate('Complete') }}',
            file: '{{ translate('File') }}',
            files: '{{ translate('Files') }}',
        }
    </script>

    <style>
        :root{
            --blue: #3490f3;
            --hov-blue: #2e7fd6;
            --soft-blue: rgba(0, 123, 255, 0.15);
            --secondary-base: {{ get_setting('secondary_base_color', '#00674F') }};
            --hov-secondary-base: {{ get_setting('secondary_base_hov_color', '#FFE600') }};
            --soft-secondary-base: {{ hex2rgba(get_setting('secondary_base_color', '#00674F'), 0.15) }};
            --gray: #9d9da6;
            --gray-dark: #8d8d8d;
            --secondary: #919199;
            --soft-secondary: rgba(145, 145, 153, 0.15);
            --success: #85b567;
            --soft-success: rgba(133, 181, 103, 0.15);
            --warning: #f3af3d;
            --soft-warning: rgba(243, 175, 61, 0.15);
            --light: #f5f5f5;
            --soft-light: #dfdfe6;
            --soft-white: #b5b5bf;
            --dark: #292933;
            --soft-dark: #1b1b28;
            --primary: {{ get_setting('base_color', '#00674F') }};
            --hov-primary: {{ get_setting('base_hov_color', '#FFE600') }};
            --soft-primary: {{ hex2rgba(get_setting('base_color', '#00674F'), 0.15) }};
        }
        body{
            font-family: 'Public Sans', sans-serif;
            font-weight: 400;
        }
        
        .pagination .page-link,
        .page-item.disabled .page-link {
            min-width: 32px;
            min-height: 32px;
            line-height: 32px;
            text-align: center;
            padding: 0;
            border: 1px solid var(--soft-light);
            font-size: 0.875rem;
            border-radius: 0 !important;
            color: var(--dark);
        }
        .pagination .page-item {
            margin: 0 5px;
        }

        .aiz-carousel.coupon-slider .slick-track{
            margin-left: 0;
        }

        .form-control:focus {
            border-width: 2px !important;
        }
        .iti__flag-container {
            padding: 2px;
        }
        .modal-content {
            border: 0 !important;
            border-radius: 0 !important;
        }

        .tagify.tagify--focus{
            border-width: 2px;
            border-color: var(--primary);
        }

        #map{
            width: 100%;
            height: 250px;
        }
        #edit_map{
            width: 100%;
            height: 250px;
        }

        .pac-container { z-index: 100000; }
    </style>

@if (get_setting('google_analytics') == 1)
    <!-- Global site tag (gtag.js) - Google Analytics -->
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('services.analytics.tracking_id') }}"></script>

    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', '{{ config('services.analytics.tracking_id') }}');
    </script>
@endif

@if (get_setting('facebook_pixel') == 1)
    <!-- Facebook Pixel Code -->
    <script>
        !function(f,b,e,v,n,t,s)
        {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
        n.callMethod.apply(n,arguments):n.queue.push(arguments)};
        if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
        n.queue=[];t=b.createElement(e);t.async=!0;
        t.src=v;s=b.getElementsByTagName(e)[0];
        s.parentNode.insertBefore(t,s)}(window, document,'script',
        'https://connect.facebook.net/en_US/fbevents.js');
        fbq('init', '{{ config('services.facebook_pixel.id') }}');
        fbq('track', 'PageView');
    </script>
    <noscript>
        <img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id={{ config('services.facebook_pixel.id') }}&ev=PageView&noscript=1"/>
    </noscript>
    <!-- End Facebook Pixel Code -->
@endif

@php
    echo get_setting('header_script');
@endphp

</head>
<body>
    <!-- aiz-main-wrapper -->
    <div class="aiz-main-wrapper d-flex flex-column bg-white">
        @php
            $user = auth()->user();
            $user_avatar = null;
            $carts = [];
            if ($user && $user->avatar_original != null) {
                $user_avatar = uploaded_asset($user->avatar_original);
            }

            $system_language = get_system_language();
            
            // if ($user != null) {
            //     $carts = App\Models\Cart::where('user_id', auth()->user()->id)->get();
            // }
        @endphp
        <!-- Header -->
        <a href="#main-content" class="kg-skip-link">{{ translate('Skip to content') }}</a>
        <style>
            .kg-skip-link { position: absolute; left: 8px; top: -100px; z-index: 2000; padding: 10px 16px; background: #fff; color: var(--primary); border: 2px solid var(--primary); border-radius: 6px; font-weight: 700; }
            .kg-skip-link:focus { top: 8px; }
        </style>
        @include('frontend.inc.nav')

        <main id="main-content" tabindex="-1">
            @yield('content')
        </main>
        
        <!-- footer -->
        @include('frontend.inc.footer')

    </div>

    {{-- Floating Buttons (All Categories / Flash Sale / Today's Deal) removed --}}
    {{-- @include('frontend.inc.floating_buttons') --}}

    @if (config('app.demo_mode') == "On")
        <!-- demo nav -->
        @include('frontend.inc.demo_nav')
    @endif

    <!-- cookies agreement -->
    {{-- @if (get_setting('show_cookies_agreement') == 'on') --}}
        @php
            $alert_location = get_setting('custom_alert_location');
            $order = in_array($alert_location, ['top-left', 'top-right']) ? 'asc' : 'desc';
            $custom_alerts = Cache::remember("custom_alerts_active_{$order}", 300, function () use ($order) {
                return App\Models\CustomAlert::where('status', 1)->orderBy('id', $order)->get();
            });
        @endphp
        
        <div class="aiz-custom-alert {{ get_setting('custom_alert_location') }}">
            @foreach ($custom_alerts as $custom_alert)
                @if($custom_alert->id == 1)
                    <div class="aiz-cookie-alert mb-3" style="box-shadow: 0px 6px 10px rgba(0, 0, 0, 0.24);">
                        <div class="p-3 px-lg-2rem rounded-0" style="background: {{ $custom_alert->background_color }};">
                            <div class="text-{{ $custom_alert->text_color }} mb-3">
                                {!! $custom_alert->description !!}
                            </div>
                            <button class="btn btn-block btn-primary rounded-0 aiz-cookie-accept">
                                {{ translate('Ok. I Understood') }}
                            </button>
                        </div>
                    </div>
                @else
                    <div class="mb-3 custom-alert-box removable-session d-none" data-key="custom-alert-box-{{ $custom_alert->id }}" data-value="removed" style="box-shadow: 0px 6px 10px rgba(0, 0, 0, 0.24);">
                        <div class="rounded-0 position-relative" style="background: {{ $custom_alert->background_color }};">
                            <a href="{{ $custom_alert->link }}" class="d-block h-100 w-100">
                                <div class="@if ($custom_alert->type == 'small') d-flex @endif">
                                    <img class="@if ($custom_alert->type == 'small') h-140px w-120px img-fit @else w-100 @endif" src="{{ uploaded_asset($custom_alert->banner) }}" alt="custom_alert">
                                    <div class="text-{{ $custom_alert->text_color }} p-2rem">
                                        {!! $custom_alert->description !!}
                                    </div>
                                </div>
                            </a>
                            <button class="absolute-top-right bg-transparent btn btn-circle btn-icon d-flex align-items-center justify-content-center text-{{ $custom_alert->text_color }} hov-text-primary set-session" data-key="custom-alert-box-{{ $custom_alert->id }}" data-value="removed" data-toggle="remove-parent" data-parent=".custom-alert-box">
                                <i class="la la-close fs-20"></i>
                            </button>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    {{-- @endif --}}

    <!-- website popup -->
    {{-- @if (get_setting('show_website_popup') == 'on') --}}
        @php
            $dynamic_popups = Cache::remember('dynamic_popups_active_v1', 300, function () {
                return App\Models\DynamicPopup::where('status', 1)->orderBy('id', 'desc')->get();
            });
        @endphp
        @foreach ($dynamic_popups as $key => $dynamic_popup)
            @if($dynamic_popup->id == 1)
                <div class="modal website-popup removable-session d-none" data-key="website-popup" data-value="removed">
                    <div class="absolute-full bg-black opacity-60"></div>
                    <div class="modal-dialog modal-dialog-centered modal-dialog-zoom modal-md mx-4 mx-md-auto">
                        <div class="modal-content position-relative border-0 rounded-0">
                            <div class="aiz-editor-data">
                                <div class="d-block">
                                    <img class="w-100" src="{{ uploaded_asset($dynamic_popup->banner) }}" alt="dynamic_popup">
                                </div>
                            </div>
                            <div class="pb-5 pt-4 px-3 px-md-2rem">
                                <h1 class="fs-30 fw-700 text-dark">{{ $dynamic_popup->title }}</h1>
                                <p class="fs-14 fw-400 mt-3 mb-4">{{ $dynamic_popup->summary }}</p>
                                @if ($dynamic_popup->show_subscribe_form == 'on')
                                    <form class="" method="POST" action="{{ route('subscribers.store') }}">
                                        @csrf
                                        <div class="form-group mb-0">
                                            <input type="email" class="form-control" placeholder="{{ translate('Your Email Address') }}" name="email" required>
                                        </div>
                                        <button type="submit" class="btn btn-block mt-3 rounded-0 text-{{ $dynamic_popup->btn_text_color }}" style="background: {{ $dynamic_popup->btn_background_color }};">
                                            {{ $dynamic_popup->btn_text }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                            <button class="absolute-top-right bg-white shadow-lg btn btn-circle btn-icon mr-n3 mt-n3 set-session" data-key="website-popup" data-value="removed" data-toggle="remove-parent" data-parent=".website-popup">
                                <i class="la la-close fs-20"></i>
                            </button>
                        </div>
                    </div>
                </div>
            @else
                <div class="modal website-popup removable-session d-none" data-key="website-popup-{{ $dynamic_popup->id }}" data-value="removed">
                    <div class="absolute-full bg-black opacity-60"></div>
                    <div class="modal-dialog modal-dialog-centered modal-dialog-zoom modal-md mx-4 mx-md-auto">
                        <div class="modal-content position-relative border-0 rounded-0">
                            <div class="aiz-editor-data">
                                <div class="d-block">
                                    <img class="w-100" src="{{ uploaded_asset($dynamic_popup->banner) }}" alt="dynamic_popup">
                                </div>
                            </div>
                            <div class="pb-5 pt-4 px-3 px-md-2rem">
                                <h1 class="fs-30 fw-700 text-dark">{{ $dynamic_popup->title }}</h1>
                                <p class="fs-14 fw-400 mt-3 mb-4">{{ $dynamic_popup->summary }}</p>
                                <a href="{{ $dynamic_popup->btn_link }}" class="btn btn-block mt-3 rounded-0 text-{{ $dynamic_popup->btn_text_color }}" style="background: {{ $dynamic_popup->btn_background_color }};">
                                    {{ $dynamic_popup->btn_text }}
                                </a>
                            </div>
                            <button class="absolute-top-right bg-white shadow-lg btn btn-circle btn-icon mr-n3 mt-n3 set-session" data-key="website-popup-{{ $dynamic_popup->id }}" data-value="removed" data-toggle="remove-parent" data-parent=".website-popup">
                                <i class="la la-close fs-20"></i>
                            </button>
                        </div>
                    </div>
                </div>
            @endif         
        @endforeach
    {{-- @endif --}}

    @include('frontend.'.get_setting('homepage_select').'.partials.modal')
    
    @include('frontend.'.get_setting('homepage_select').'.partials.account_delete_modal')
    @include('backend.inc.post_links')

    <div class="modal fade" id="addToCart">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-zoom product-modal" id="modal-size" role="document">
            <div class="modal-content position-relative">
                <div class="c-preloader text-center p-3">
                    <i class="las la-spinner la-spin la-3x"></i>
                </div>
                <button type="button" class="close absolute-top-right btn-icon close z-1 btn-circle bg-gray mr-2 mt-2 d-flex justify-content-center align-items-center" data-dismiss="modal" aria-label="Close" style="background: #ededf2; width: calc(2rem + 2px); height: calc(2rem + 2px);">
                    <span aria-hidden="true" class="fs-24 fw-700" style="margin-left: 2px;">&times;</span>
                </button>
                <div id="addToCart-modal-body">

                </div>
            </div>
        </div>
    </div>

    @yield('modal')

    <!-- SCRIPTS -->
    <script src="{{ static_asset('assets/js/vendors.js') }}"></script>
    <script src="{{ static_asset('assets/js/aiz-core.js?v=') }}{{ @filemtime(public_path('assets/js/aiz-core.js')) ?: '1' }}"></script>
    <script>
        (function () {
            function hasXsrfCookie() {
                return document.cookie.indexOf('XSRF-TOKEN=') !== -1;
            }
            if (hasXsrfCookie()) {
                return;
            }
            var csrfPromise = null;
            function applyToken(token) {
                if (!token) return;
                if (window.AIZ && AIZ.data) {
                    AIZ.data.csrf = token;
                }
                var meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', token);
                var inputs = document.querySelectorAll('input[name="_token"]');
                for (var i = 0; i < inputs.length; i++) {
                    inputs[i].value = token;
                }
                if (window.jQuery) {
                    jQuery.ajaxSetup({ headers: { 'X-CSRF-TOKEN': token } });
                }
            }
            function ensureCsrf() {
                if (hasXsrfCookie()) {
                    return Promise.resolve(window.AIZ && AIZ.data ? AIZ.data.csrf : '');
                }
                if (!csrfPromise) {
                    csrfPromise = fetch('{{ url('/refresh-csrf') }}', { credentials: 'same-origin' })
                        .then(function (r) { return r.ok ? r.text() : ''; })
                        .then(function (token) {
                            token = (token || '').trim();
                            if (!token) {
                                csrfPromise = null;
                                return '';
                            }
                            applyToken(token);
                            return token;
                        })
                        .catch(function () {
                            csrfPromise = null;
                            return '';
                        });
                }
                return csrfPromise;
            }
            window.kgEnsureCsrf = ensureCsrf; // lets buy buttons fetch the token early
            document.addEventListener('submit', function (e) {
                var form = e.target;
                if (!form || hasXsrfCookie() || (form.method || 'get').toLowerCase() === 'get') {
                    return;
                }
                e.preventDefault();
                ensureCsrf().then(function (token) {
                    var tokInput = form.querySelector('input[name="_token"]');
                    if (tokInput && token) tokInput.value = token;
                    HTMLFormElement.prototype.submit.call(form);
                });
            }, true);
            if (window.jQuery) {
                var origAjax = jQuery.ajax;
                jQuery.ajax = function (url, options) {
                    var settings = typeof url === 'object' ? jQuery.extend({}, url) : jQuery.extend({}, options, { url: url });
                    var method = (settings.type || settings.method || 'GET').toUpperCase();
                    if (method === 'GET' || method === 'HEAD' || hasXsrfCookie()) {
                        return origAjax.apply(this, arguments);
                    }
                    var dfd = jQuery.Deferred();
                    var jqXhr = null;
                    ensureCsrf().then(function (token) {
                        if (token) {
                            settings.headers = jQuery.extend({}, settings.headers, { 'X-CSRF-TOKEN': token });
                            if (settings.data instanceof FormData) {
                                settings.data.set('_token', token);
                            } else if (Array.isArray(settings.data)) {
                                var updated = false;
                                settings.data.forEach(function (item) {
                                    if (item && item.name === '_token') { item.value = token; updated = true; }
                                });
                                if (!updated) settings.data.push({ name: '_token', value: token });
                            } else if (settings.data && typeof settings.data === 'object') {
                                settings.data._token = token;
                            } else if (typeof settings.data === 'string' && settings.data.indexOf('_token=') !== -1) {
                                settings.data = settings.data.replace(/(_token=)[^&]*/g, '$1' + encodeURIComponent(token));
                            }
                        }
                        jqXhr = origAjax.call(jQuery, settings).done(dfd.resolve).fail(dfd.reject);
                    });
                    return dfd.promise({
                        abort: function () {
                            if (jqXhr && jqXhr.abort) {
                                jqXhr.abort();
                            }
                        }
                    });
                };
            }
        })();
    </script>



    @if (get_setting('facebook_chat') == 1)
        <script type="text/javascript">
            window.fbAsyncInit = function() {
                FB.init({
                  xfbml            : true,
                  version          : 'v3.3'
                });
              };

              (function(d, s, id) {
              var js, fjs = d.getElementsByTagName(s)[0];
              if (d.getElementById(id)) return;
              js = d.createElement(s); js.id = id;
              js.src = 'https://connect.facebook.net/en_US/sdk/xfbml.customerchat.js';
              fjs.parentNode.insertBefore(js, fjs);
            }(document, 'script', 'facebook-jssdk'));
        </script>
        <div id="fb-root"></div>
        <!-- Your customer chat code -->
        <div class="fb-customerchat"
          attribution=setup_tool
          page_id="{{ config('services.facebook_pixel.page_id') }}">
        </div>
    @endif

    <script>
        @foreach (session('flash_notification', collect())->toArray() as $message)
            AIZ.plugins.notify('{{ $message['level'] }}', '{{ $message['message'] }}');
        @endforeach
    </script>

    <script>
        $(document).ready(function() {
            var categoryMenuCache = new Map();
            function loadSubCategories(el){
                var $menu = $(el).find('.sub-cat-menu');
                var catId = $(el).data('id');
                if(!catId || $menu.hasClass('loaded') || $menu.hasClass('loading')){
                    return;
                }
                if (categoryMenuCache.has(catId)) {
                    $menu.addClass('loaded').html(categoryMenuCache.get(catId));
                    return;
                }
                $menu.addClass('loading');
                $.get('{{ route('category.elements') }}', {
                    id: catId
                }, function(data){
                    categoryMenuCache.set(catId, data);
                    $menu.removeClass('loading').addClass('loaded').html(data);
                }).fail(function(){
                    $menu.removeClass('loading');
                });
            }

            // Mark one category as active so its subcategory panel stays visible
            function activateCategory(el){
                $(el).addClass('active').siblings('.category-nav-element').removeClass('active');
                loadSubCategories(el);
            }

            $('.category-nav-element').each(function(i, el) {
                $(el).on('mouseover', function(){
                    activateCategory(el);
                });
            });

            // "All" button: when the menu opens, show the active (or first) category's subcategories
            $('#category-menu-bar').on('click', function(){
                var $items = $('#click-category-menu .category-nav-element');
                var $active = $items.filter('.active');
                activateCategory($active.length ? $active[0] : $items[0]);
            });

            if ($('#lang-change').length > 0) {
                $('#lang-change .dropdown-menu a').each(function() {
                    $(this).on('click', function(e){
                        e.preventDefault();
                        var $this = $(this);
                        var locale = $this.data('flag');
                        $.post('{{ route('language.change') }}',{_token: AIZ.data.csrf, locale:locale}, function(data){
                            location.reload();
                        });

                    });
                });
            }

            if ($('#currency-change').length > 0) {
                $('#currency-change .dropdown-menu a').each(function() {
                    $(this).on('click', function(e){
                        e.preventDefault();
                        var $this = $(this);
                        var currency_code = $this.data('currency');
                        $.post('{{ route('currency.change') }}',{_token: AIZ.data.csrf, currency_code:currency_code}, function(data){
                            location.reload();
                        });

                    });
                });
            }
        });

        var searchDebounceTimer = null;
        var activeSearchXhr = null;
        var searchResultCache = new Map();

        $('.live-search-input').on('keyup', function(){
            var $input = $(this);
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(function () {
                search($input, false);
            }, 280);
        });

        $('.live-search-input').on('focus', function(){
            var $input = $(this);
            if ($input.val().trim().length >= 2) {
                search($input, false);
            }
        });

        // Arrow button: fetch and show the result list for the typed keyword
        $('.live-search-btn').on('click', function(e){
            e.preventDefault();
            clearTimeout(searchDebounceTimer);
            var $input = $(this).closest('.live-search-scope').find('.live-search-input');
            $input.trigger('focus');
            search($input, true);
        });

        function renderSearchResult($box, $nothing, $content, $loader, searchKey, data) {
            if(data == '0'){
                $content.html(null);
                $nothing.removeClass('d-none').html('{{ translate('Sorry, nothing found for') }} <strong>"'+$('<div>').text(searchKey).html()+'"</strong>');
                $loader.addClass('d-none');
            }
            else{
                $nothing.addClass('d-none').html(null);
                $content.html(data);
                $loader.addClass('d-none');
            }
        }

        function search($input, immediate){
            var $scope = $input.closest('.live-search-scope');
            var $box = $scope.find('.typed-search-box');
            var $nothing = $box.find('.search-nothing');
            var $content = $box.find('.search-content');
            var $loader = $box.find('.search-preloader');
            var searchKey = ($input.val() || '').trim();
            var minLength = immediate ? 1 : 2;
            if(searchKey.length >= minLength){
                $('body').addClass("typed-search-box-shown");
                $box.removeClass('d-none');

                var cacheKey = searchKey.toLowerCase();
                if (searchResultCache.has(cacheKey)) {
                    renderSearchResult($box, $nothing, $content, $loader, searchKey, searchResultCache.get(cacheKey));
                    return;
                }

                $loader.removeClass('d-none');
                if (activeSearchXhr && activeSearchXhr.readyState !== 4) {
                    activeSearchXhr.abort();
                }
                activeSearchXhr = $.get('{{ route('search.ajax') }}', { search: searchKey }, function(data){
                    if (searchResultCache.size >= 30) {
                        var oldestKey = searchResultCache.keys().next().value;
                        searchResultCache.delete(oldestKey);
                    }
                    searchResultCache.set(cacheKey, data);
                    if (($input.val() || '').trim() !== searchKey) {
                        return;
                    }
                    renderSearchResult($box, $nothing, $content, $loader, searchKey, data);
                }).fail(function(jqXHR, textStatus){
                    if (textStatus !== 'abort') {
                        $loader.addClass('d-none');
                    }
                });
            }
            else {
                if (activeSearchXhr && activeSearchXhr.readyState !== 4) {
                    activeSearchXhr.abort();
                }
                $box.addClass('d-none');
                $('body').removeClass("typed-search-box-shown");
            }
        }

        $(".aiz-user-top-menu").on("mouseover", function (event) {
            $(".hover-user-top-menu").addClass('active');
        })
        .on("mouseout", function (event) {
            $(".hover-user-top-menu").removeClass('active');
        });

        $(document).on("click", function(event){
            var $trigger = $("#category-menu-bar");
            if($trigger !== event.target && !$trigger.has(event.target).length){
                $("#click-category-menu").slideUp("fast");;
                $("#category-menu-bar-icon").removeClass('show');
            }   
        });

        function updateNavCart(view,count){
            $('.cart-count').html(count);
            $('#cart_items').html(view);
        }

        function removeFromCart(key){
            $.post('{{ route('cart.removeFromCart') }}', {
                _token  : AIZ.data.csrf,
                id      :  key
            }, function(data){
                updateNavCart(data.nav_cart_view,data.cart_count);
                $('#cart-summary').html(data.cart_view);
                AIZ.plugins.notify('success', "{{ translate('Item has been removed from cart') }}");
                $('#cart_items_sidenav').html(parseInt($('#cart_items_sidenav').html())-1);
            });
        }

        function showLoginModal() {
            $('#login_modal').modal();
        }

        function addToCompare(id){
            $.post('{{ route('compare.addToCompare') }}', {_token: AIZ.data.csrf, id:id}, function(data){
                $('#compare').html(data);
                AIZ.plugins.notify('success', "{{ translate('Item has been added to compare list') }}");
                $('#compare_items_sidenav').html(parseInt($('#compare_items_sidenav').html())+1);
            });
        }

        function addToWishList(id){
            @if (Auth::check() && Auth::user()->user_type == 'customer')
                $.post('{{ route('wishlists.store') }}', {_token: AIZ.data.csrf, id:id}, function(data){
                    if(data != 0){
                        $('#wishlist').html(data);
                        AIZ.plugins.notify('success', "{{ translate('Item has been added to wishlist') }}");
                    }
                    else{
                        AIZ.plugins.notify('warning', "{{ translate('Please login first') }}");
                    }
                });
            @elseif(Auth::check() && Auth::user()->user_type != 'customer')
                AIZ.plugins.notify('warning', "{{ translate('Please Login as a customer to add products to the WishList.') }}");
            @else
                AIZ.plugins.notify('warning', "{{ translate('Please login first') }}");
            @endif
        }

        function showAddToCartModal(id){
            if(!$('#modal-size').hasClass('modal-lg')){
                $('#modal-size').addClass('modal-lg');
            }
            $('#addToCart-modal-body').html(null);
            $('#addToCart').modal();
            $('.c-preloader').show();
            $.post('{{ route('cart.showCartModal') }}', {_token: AIZ.data.csrf, id:id}, function(data){
                $('.c-preloader').hide();
                $('#addToCart-modal-body').html(data);
                AIZ.plugins.slickCarousel();
                AIZ.plugins.zoom();
                AIZ.extra.plusMinus();
                getVariantPrice();
            });
        }

        $('#option-choice-form input').on('change', function(){
            getVariantPrice();
        });

        function getVariantPrice(){
            if($('#option-choice-form input[name=quantity]').val() > 0 && checkAddToCartValidity()){
                var params = new URLSearchParams();
                $('#option-choice-form').serializeArray().forEach(function (item) {
                    if (item && item.name && item.name !== '_token') {
                        params.append(item.name, item.value);
                    }
                });
                $.ajax({
                    type:"GET",
                    url: '{{ route('products.variant_price') }}',
                    data: params.toString(),
                    success: function(data){
                        $('.product-gallery-thumb .carousel-box').each(function (i) {
                            if($(this).data('variation') && data.variation == $(this).data('variation')){
                                $('.product-gallery-thumb').slick('slickGoTo', i);
                            }
                        })

                        $('#option-choice-form #chosen_price_div').removeClass('d-none');
                        $('#option-choice-form #chosen_price_div #chosen_price').html(data.price);
                        $('#available-quantity').html(data.quantity);
                        $('.input-number').prop('max', data.max_limit);
                        if(parseInt(data.in_stock) == 0 && data.digital  == 0){
                           $('.buy-now').addClass('d-none');
                           $('.add-to-cart').addClass('d-none');
                           $('.out-of-stock').removeClass('d-none');
                        }
                        else{
                           $('.buy-now').removeClass('d-none');
                           $('.add-to-cart').removeClass('d-none');
                           $('.out-of-stock').addClass('d-none');
                        }

                        AIZ.extra.plusMinus();
                    }
                });
            }
        }

        function checkAddToCartValidity(){
            var names = {};
            $('#option-choice-form input:radio').each(function() { // find unique names
                names[$(this).attr('name')] = true;
            });
            var count = 0;
            $.each(names, function() { // then count them
                count++;
            });

            if($('#option-choice-form input:radio:checked').length == count){
                return true;
            }

            return false;
        }

        function addToCart(){
            @if (Auth::check() && Auth::user()->user_type != 'customer')
                AIZ.plugins.notify('warning', "{{ translate('Please Login as a customer to add products to the Cart.') }}");
                return false;
            @endif

            if(checkAddToCartValidity()) {
                $('#addToCart').modal();
                $('.c-preloader').show();
                $.ajax({
                    type:"POST",
                    url: '{{ route('cart.addToCart') }}',
                    data: $('#option-choice-form').serializeArray(),
                    success: function(data){
                       $('#addToCart-modal-body').html(null);
                       $('.c-preloader').hide();
                       $('#modal-size').removeClass('modal-lg');
                       $('#addToCart-modal-body').html(data.modal_view);
                       AIZ.extra.plusMinus();
                       AIZ.plugins.slickCarousel();
                       updateNavCart(data.nav_cart_view,data.cart_count);
                    }
                });

                if ("{{ get_setting('facebook_pixel') }}" == 1){
                    // Facebook Pixel AddToCart Event
                    fbq('track', 'AddToCart', {content_type: 'product'});
                    // Facebook Pixel AddToCart Event
                }
            }
            else{
                AIZ.plugins.notify('warning', "{{ translate('Please choose all the options') }}");
            }
        }

        // Buy Now: add to cart and go straight to the cart page. The server skips building the
        // "added to cart" pop-up for this (buy_now flag in CartController@addToCart); the pop-up
        // only opens when something is wrong (out of stock, minimum quantity, ...).
        var buyNowBusy = false;
        function buyNow(){
            @if (Auth::check() && Auth::user()->user_type != 'customer')
                AIZ.plugins.notify('warning', "{{ translate('Please Login as a customer to add products to the Cart.') }}");
                return false;
            @endif

            if (!checkAddToCartValidity()) {
                AIZ.plugins.notify('warning', "{{ translate('Please choose all the options') }}");
                return;
            }
            if (buyNowBusy) return;
            buyNowBusy = true;

            var $btns = $('.buy-now[onclick^="buyNow"]');
            $btns.prop('disabled', true).addClass('kg-busy').attr('aria-busy', 'true');
            function done(){ buyNowBusy = false; $btns.prop('disabled', false).removeClass('kg-busy').removeAttr('aria-busy'); }

            var formData = $('#option-choice-form').serializeArray();
            formData.push({ name: 'buy_now', value: 1 });
            $.ajax({
                type: "POST",
                url: '{{ route('cart.addToCart') }}',
                data: formData,
                success: function(data){
                    if (data.status == 1) {
                        if ("{{ get_setting('facebook_pixel') }}" == 1 && window.fbq) { fbq('track', 'AddToCart', {content_type: 'product'}); }
                        window.location.assign("{{ route('cart') }}"); // spinner stays until the cart page loads
                        return;
                    }
                    done();
                    $('#modal-size').removeClass('modal-lg');
                    $('#addToCart-modal-body').html(data.modal_view);
                    $('#addToCart').modal();
                },
                error: function(){
                    done();
                    AIZ.plugins.notify('danger', "{{ translate('Something went wrong') }}");
                }
            });
        }

        // Start fetching the security token as soon as the shopper points at, touches or focuses
        // a buy button, so the click itself does not wait for it.
        $(document).one('pointerenter touchstart focusin', '.add-to-cart, .buy-now', function(){
            if (window.kgEnsureCsrf) window.kgEnsureCsrf();
        });

        // Browsers can restore this page from the back/forward cache with the button still busy
        window.addEventListener('pageshow', function(){ buyNowBusy = false; $('.buy-now.kg-busy').prop('disabled', false).removeClass('kg-busy').removeAttr('aria-busy'); });

        function bid_single_modal(bid_product_id, min_bid_amount){
            @if (Auth::check() && (isCustomer() || isSeller()))
                var min_bid_amount_text = "({{ translate('Min Bid Amount: ') }}"+min_bid_amount+")";
                $('#min_bid_amount').text(min_bid_amount_text);
                $('#bid_product_id').val(bid_product_id);
                $('#bid_amount').attr('min', min_bid_amount);
                $('#bid_for_product').modal('show');
            @elseif (Auth::check() && isAdmin())
                AIZ.plugins.notify('warning', '{{ translate('Sorry, Only customers & Sellers can Bid.') }}');
            @else
                $('#login_modal').modal('show');
            @endif
        }
        
        function clickToSlide(btn,id){
            $('#'+id+' .aiz-carousel').find('.'+btn).trigger('click');
            $('#'+id+' .slide-arrow').removeClass('link-disable');
            var arrow = btn=='slick-prev' ? 'arrow-prev' : 'arrow-next';
            if ($('#'+id+' .aiz-carousel').find('.'+btn).hasClass('slick-disabled')) {
                $('#'+id).find('.'+arrow).addClass('link-disable');
            }
        }

        function goToView(params) {
            document.getElementById(params).scrollIntoView({behavior: "smooth", block: "center"});
        }

        function copyCouponCode(code){
            navigator.clipboard.writeText(code);
            AIZ.plugins.notify('success', "{{ translate('Coupon Code Copied') }}");
        }

        $(document).ready(function(){
            $('.cart-animate').animate({margin : 0}, "slow");

            $({deg: 0}).animate({deg: 360}, {
                duration: 2000,
                step: function(now) {
                    $('.cart-rotate').css({
                        transform: 'rotate(' + now + 'deg)'
                    });
                }
            });

            setTimeout(function(){
                $('.cart-ok').css({ fill: '#d43533' });
            }, 2000);
            
        });
    </script>

    
    <script type="text/javascript">
        if ($('input[name=country_code]').length > 0){
            // Country Code
            var isPhoneShown = true,
                countryData = window.intlTelInputGlobals.getCountryData(),
                input = document.querySelector("#phone-code");

            for (var i = 0; i < countryData.length; i++) {
                var country = countryData[i];
                if (country.iso2 == 'bd') {
                    country.dialCode = '88';
                }
            }

            var iti = intlTelInput(input, {
                separateDialCode: true,
                utilsScript: "{{ static_asset('assets/js/intlTelutils.js') }}?1590403638580",
                onlyCountries: @php echo get_active_countries()->pluck('code') @endphp,
                customPlaceholder: function(selectedCountryPlaceholder, selectedCountryData) {
                    if (selectedCountryData.iso2 == 'bd') {
                        return "01xxxxxxxxx";
                    }
                    return selectedCountryPlaceholder;
                }
            });

            var country = iti.getSelectedCountryData();
            $('input[name=country_code]').val(country.dialCode);

            input.addEventListener("countrychange", function(e) {
                // var currentMask = e.currentTarget.placeholder;
                var country = iti.getSelectedCountryData();
                $('input[name=country_code]').val(country.dialCode);

            });

            function toggleEmailPhone(el) {
                if (isPhoneShown) {
                    $('.phone-form-group').addClass('d-none');
                    $('.email-form-group').removeClass('d-none');
                    $('input[name=phone]').val(null);
                    isPhoneShown = false;
                    $(el).html('*{{ translate('Use Phone Number Instead') }}');
                } else {
                    $('.phone-form-group').removeClass('d-none');
                    $('.email-form-group').addClass('d-none');
                    $('input[name=email]').val(null);
                    isPhoneShown = true;
                    $(el).html('<i>*{{ translate('Use Email Instead') }}</i>');
                }
            }
        }
    </script>

    <script>
        var acc = document.getElementsByClassName("aiz-accordion-heading");
        var i;
        for (i = 0; i < acc.length; i++) {
            acc[i].addEventListener("click", function() {
                this.classList.toggle("active");
                var panel = this.nextElementSibling;
                if (panel.style.maxHeight) {
                    panel.style.maxHeight = null;
                } else {
                    panel.style.maxHeight = panel.scrollHeight + "px";
                }
            });
        }
    </script>

    <script>
        function showFloatingButtons() {
            document.querySelector('.floating-buttons-section').classList.toggle('show');;
        }
    </script>

    @if (config('app.demo_mode') == "On")
        <script>
            var demoNav = document.querySelector('.aiz-demo-nav');
            var menuBtn = document.querySelector('.aiz-demo-nav-toggler');
            var lineOne = document.querySelector('.aiz-demo-nav-toggler .aiz-demo-nav-btn .line--1');
            var lineTwo = document.querySelector('.aiz-demo-nav-toggler .aiz-demo-nav-btn .line--2');
            var lineThree = document.querySelector('.aiz-demo-nav-toggler .aiz-demo-nav-btn .line--3');
            menuBtn.addEventListener('click', () => {
                toggleDemoNav();
            });

            function toggleDemoNav() {
                // demoNav.classList.toggle('show');
                demoNav.classList.toggle('shadow-none');
                lineOne.classList.toggle('line-cross');
                lineTwo.classList.toggle('line-fade-out');
                lineThree.classList.toggle('line-cross');
                if ($('.aiz-demo-nav-toggler').hasClass('show')) {
                    $('.aiz-demo-nav-toggler').removeClass('show');
                    demoHideOverlay();
                }else{
                    $('.aiz-demo-nav-toggler').addClass('show');
                    demoShowOverlay();
                }
            }

            $('.aiz-demos').click(function(e){
                if (!e.target.closest('.aiz-demos .aiz-demo-content')) {
                    toggleDemoNav();
                }
            });

            function demoShowOverlay(){
                $('.top-banner').removeClass('z-1035').addClass('z-1');
                $('.top-navbar').removeClass('z-1035').addClass('z-1');
                $('header').removeClass('z-1020').addClass('z-1');
                $('.aiz-demos').addClass('show');
            }

            function demoHideOverlay(cls=null){
                if($('.aiz-demos').hasClass('show')){
                    $('.aiz-demos').removeClass('show');
                    $('.top-banner').delay(800).removeClass('z-1').addClass('z-1035');
                    $('.top-navbar').delay(800).removeClass('z-1').addClass('z-1035');
                    $('header').delay(800).removeClass('z-1').addClass('z-1020');
                }
            }
        </script>
    @endif

    @yield('script')

    @php
        echo get_setting('footer_script');
    @endphp

</body>
</html>
