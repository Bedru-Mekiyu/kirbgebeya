@extends('auth.layouts.authentication')

@section('css')
    <style>
        /* Customer login: split layout. Left = green "market stall" panel built from real product photos
           (or the admin "customer login page image" if one is set). Right = focused form column. */
        .kg-auth { min-height: 100vh; display: flex; background: #fff; }
        .kg-auth-panel {
            flex: 0 0 52%; position: relative; overflow: hidden;
            background: var(--primary); color: #fff;
            display: flex; flex-direction: column; justify-content: center;
            padding: 56px clamp(40px, 5vw, 80px);
        }
        .kg-auth-panel--image { padding: 0; }
        .kg-auth-panel--image img { width: 100%; height: 100%; object-fit: cover; }
        .kg-mosaic {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px;
            max-width: 560px; margin-bottom: 44px;
        }
        .kg-mosaic figure { margin: 0; aspect-ratio: 1 / 1; border-radius: 14px; overflow: hidden; background: rgba(255, 255, 255, .12); }
        .kg-mosaic figure:nth-child(2), .kg-mosaic figure:nth-child(5) { transform: translateY(22px); }
        .kg-mosaic img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .kg-auth-tagline { font-size: clamp(26px, 2.4vw, 36px); line-height: 1.15; font-weight: 700; max-width: 16ch; margin: 0 0 12px; letter-spacing: -.01em; }
        .kg-auth-sub { font-size: 15px; line-height: 1.55; color: rgba(255, 255, 255, .8); max-width: 42ch; margin: 0; }

        .kg-auth-main { flex: 1 1 auto; display: flex; flex-direction: column; padding: 28px clamp(20px, 4vw, 56px); }
        .kg-auth-back { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 600; color: #1c1c1c; align-self: flex-start; }
        .kg-auth-back:hover { color: var(--primary); text-decoration: none; }
        .kg-auth-back i { font-size: 18px; }
        .kg-auth-form { width: 100%; max-width: 400px; margin: auto; padding: 32px 0; }
        .kg-auth-logo { height: 40px; width: auto; margin-bottom: 28px; }
        .kg-auth-title { font-size: 28px; line-height: 1.2; font-weight: 700; color: #1c1c1c; margin: 0 0 8px; letter-spacing: -.01em; }
        .kg-auth-lead { font-size: 15px; line-height: 1.5; color: #6b6b6b; margin: 0 0 28px; }

        .kg-auth-form label.kg-label { display: block; font-size: 13px; font-weight: 600; color: #1c1c1c; margin-bottom: 6px; }
        .kg-auth-form .form-control {
            height: 48px; border-radius: 10px !important; border: 1px solid #e0e0e0;
            padding: 0 14px; font-size: 15px; color: #1c1c1c; box-shadow: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .kg-auth-form .form-control::placeholder { color: #9a9a9a; }
        .kg-auth-form .form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(0, 0, 0, .06); }
        .kg-auth-form .form-control.is-invalid { border-color: #dc3545; }
        .kg-auth-form .form-group { margin-bottom: 18px; }
        .kg-auth-form .password-toggle { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 22px; color: #6b6b6b; cursor: pointer; }
        .kg-auth-form #password { padding-right: 46px; }
        .kg-auth-row { display: flex; align-items: center; justify-content: space-between; margin: 4px 0 24px; }
        .kg-auth-row .aiz-checkbox { margin: 0; }
        .kg-auth-row .aiz-checkbox span:first-of-type { font-size: 14px; color: #1c1c1c; }
        .kg-auth-link { font-size: 14px; font-weight: 600; color: var(--primary); }
        .kg-auth-link:hover { text-decoration: underline; color: var(--primary); }
        .kg-auth-submit { height: 48px; border-radius: 10px !important; font-size: 15px; font-weight: 600; }
        .kg-auth-form :focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }

        .kg-auth-or { display: flex; align-items: center; gap: 12px; color: #6b6b6b; font-size: 13px; margin: 24px 0 16px; }
        .kg-auth-or::before, .kg-auth-or::after { content: ""; flex: 1; height: 1px; background: #e0e0e0; }
        .kg-social { display: grid; gap: 10px; }
        .kg-social a {
            display: flex; align-items: center; justify-content: center; gap: 10px;
            height: 46px; border: 1px solid #e0e0e0; border-radius: 10px;
            font-size: 14px; font-weight: 600; color: #1c1c1c;
        }
        .kg-social a:hover { border-color: #1c1c1c; text-decoration: none; }
        .kg-social i { font-size: 20px; }
        .kg-auth-switch { font-size: 14px; color: #6b6b6b; text-align: center; margin: 28px 0 0; }

        @media (max-width: 991.98px) {
            .kg-auth-panel { display: none; }
            .kg-auth-main { padding: 20px; }
            .kg-auth-form { padding-top: 24px; }
        }
        @media (prefers-reduced-motion: reduce) { .kg-auth-form .form-control { transition: none; } }
    </style>
@endsection

@section('content')
    @php
        $login_page_image = get_setting('customer_login_page_image');
        $mosaic_products = $login_page_image ? collect() : \Illuminate\Support\Facades\Cache::remember('login_mosaic_products_v1', 3600, function () {
            return filter_products(\App\Models\Product::with('thumbnail')->whereNotNull('thumbnail_img'))
                ->orderBy('num_of_sale', 'desc')->orderBy('id', 'desc')->limit(6)->get();
        });
        $header_logo = get_setting('header_logo');
        $logo_src = $header_logo ? uploaded_asset($header_logo) : static_asset('assets/img/logo.png');
        $site_name = get_setting('website_name') ?: config('app.name');
    @endphp

    <div class="kg-auth">
        <!-- Brand panel (desktop) -->
        @if ($login_page_image)
            <aside class="kg-auth-panel kg-auth-panel--image" aria-hidden="true">
                <img src="{{ uploaded_asset($login_page_image) }}" alt="">
            </aside>
        @else
            <aside class="kg-auth-panel">
                @if ($mosaic_products->count() >= 3)
                    <div class="kg-mosaic" aria-hidden="true">
                        @foreach ($mosaic_products->take($mosaic_products->count() >= 6 ? 6 : 3) as $mp)
                            <figure><img src="{{ get_image($mp->thumbnail) }}" alt="" loading="lazy"
                                    onerror="this.parentNode.style.visibility='hidden'"></figure>
                        @endforeach
                    </div>
                @endif
                <p class="kg-auth-tagline">{{ translate('Your neighbourhood market, online.') }}</p>
                <p class="kg-auth-sub">{{ translate('Groceries, electronics, fashion and more from sellers near you, in one place.') }}</p>
            </aside>
        @endif

        <!-- Form column -->
        <main class="kg-auth-main">
            <a href="{{ route('home') }}" class="kg-auth-back">
                <i class="las la-arrow-left"></i>{{ translate('Back to store') }}
            </a>

            <div class="kg-auth-form">
                <a href="{{ route('home') }}" aria-label="{{ $site_name }}">
                    <img src="{{ $logo_src }}" alt="{{ $site_name }}" class="kg-auth-logo">
                </a>
                <h1 class="kg-auth-title">{{ translate('Welcome back') }}</h1>
                <p class="kg-auth-lead">{{ translate('Log in to track your orders, see your wishlist and check out faster.') }}</p>

                <form class="form-default" role="form" action="{{ route('login') }}" method="POST">
                    @csrf

                    <!-- Email or Phone -->
                    @if (addon_is_activated('otp_system'))
                        <div class="form-group phone-form-group mb-1">
                            <label for="phone-code" class="kg-label">{{ translate('Phone') }}</label>
                            <input type="tel" id="phone-code" class="form-control{{ $errors->has('phone') ? ' is-invalid' : '' }}" value="{{ old('phone') }}" placeholder="" name="phone" autocomplete="tel">
                        </div>

                        <input type="hidden" name="country_code" value="">

                        <div class="form-group email-form-group mb-1 d-none">
                            <label for="email" class="kg-label">{{ translate('Email') }}</label>
                            <input type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email') }}" placeholder="{{ translate('you@example.com') }}" name="email" id="email" autocomplete="email">
                            @if ($errors->has('email'))
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $errors->first('email') }}</strong>
                                </span>
                            @endif
                        </div>

                        <div class="form-group text-right">
                            <button class="btn btn-link p-0 kg-auth-link fs-13" type="button" onclick="toggleEmailPhone(this)">{{ translate('Use Email Instead') }}</button>
                        </div>
                    @else
                        <div class="form-group">
                            <label for="email" class="kg-label">{{ translate('Email') }}</label>
                            <input type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email') }}" placeholder="{{ translate('you@example.com') }}" name="email" id="email" autocomplete="email" autofocus>
                            @if ($errors->has('email'))
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $errors->first('email') }}</strong>
                                </span>
                            @endif
                        </div>
                    @endif

                    <!-- Password -->
                    <div class="form-group">
                        <label for="password" class="kg-label">{{ translate('Password') }}</label>
                        <div class="position-relative">
                            <input type="password" class="form-control{{ $errors->has('password') ? ' is-invalid' : '' }}" placeholder="{{ translate('Enter your password') }}" name="password" id="password" autocomplete="current-password">
                            <i class="password-toggle las la-eye" role="button" tabindex="0" aria-label="{{ translate('Show password') }}"></i>
                        </div>
                    </div>

                    <div class="kg-auth-row">
                        <label class="aiz-checkbox">
                            <input type="checkbox" name="remember" {{ old('remember') ? 'checked' : '' }}>
                            <span class="has-transition">{{ translate('Remember me') }}</span>
                            <span class="aiz-square-check"></span>
                        </label>
                        <a href="{{ route('password.request') }}" class="kg-auth-link">{{ translate('Forgot password?') }}</a>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block kg-auth-submit">{{ translate('Log in') }}</button>
                </form>

                <!-- DEMO MODE -->
                @if (config('app.demo_mode') == "On")
                    <div class="mt-4">
                        <table class="table table-bordered mb-0">
                            <tbody>
                                <tr>
                                    <td>{{ translate('Customer Account')}}</td>
                                    <td class="text-center">
                                        <button class="btn btn-info btn-sm" onclick="autoFillCustomer()">{{ translate('Copy credentials') }}</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif

                <!-- Social Login -->
                @if (get_setting('google_login') == 1 || get_setting('facebook_login') == 1 || get_setting('twitter_login') == 1 || get_setting('apple_login') == 1)
                    <div class="kg-auth-or">{{ translate('or') }}</div>
                    <div class="kg-social">
                        @if (get_setting('google_login') == 1)
                            <a href="{{ route('social.login', ['provider' => 'google']) }}"><i class="lab la-google"></i>{{ translate('Continue with Google') }}</a>
                        @endif
                        @if (get_setting('facebook_login') == 1)
                            <a href="{{ route('social.login', ['provider' => 'facebook']) }}"><i class="lab la-facebook-f"></i>{{ translate('Continue with Facebook') }}</a>
                        @endif
                        @if (get_setting('apple_login') == 1)
                            <a href="{{ route('social.login', ['provider' => 'apple']) }}"><i class="lab la-apple"></i>{{ translate('Continue with Apple') }}</a>
                        @endif
                        @if (get_setting('twitter_login') == 1)
                            <a href="{{ route('social.login', ['provider' => 'twitter']) }}"><i class="lab la-twitter"></i>{{ translate('Continue with X') }}</a>
                        @endif
                    </div>
                @endif

                <p class="kg-auth-switch">
                    {{ translate('New to') }} {{ $site_name }}?
                    <a href="{{ route('user.registration') }}" class="kg-auth-link ml-1">{{ translate('Create an account') }}</a>
                </p>
            </div>
        </main>
    </div>
@endsection

@section('script')
    <script>
        function autoFillCustomer(){
            $('#email').val('customer@example.com');
            $('#password').val('123456');
        }
        // Keyboard support for the show/hide password icon
        $(document).on('keydown', '.password-toggle', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $(this).trigger('click'); }
        });
    </script>
@endsection
