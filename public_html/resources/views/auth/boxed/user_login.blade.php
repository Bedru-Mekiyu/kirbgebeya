@extends('auth.layouts.authentication')

@section('css')
    @include('auth.boxed.partials.kg_auth_styles')
@endsection

@section('content')
    @php
        $header_logo = get_setting('header_logo');
        $logo_src = $header_logo ? uploaded_asset($header_logo) : static_asset('assets/img/logo.png');
        $site_name = get_setting('website_name') ?: config('app.name');
    @endphp

    <div class="kg-auth">
        <!-- Brand panel (desktop) -->
        @include('auth.boxed.partials.kg_auth_panel', [
            'panel_image_setting' => 'customer_login_page_image',
            'panel_title' => translate('Your neighbourhood market, online.'),
            'panel_sub' => translate('Groceries, electronics, fashion and more from sellers near you, in one place.'),
        ])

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
