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
        <!-- Brand panel (desktop): admin "customer register page image" if set, otherwise the product mosaic -->
        @include('auth.boxed.partials.kg_auth_panel', [
            'panel_image_setting' => 'customer_register_page_image',
            'panel_title' => translate('Join your neighbourhood market.'),
            'panel_sub' => translate('Create a free account to save favourites, check out faster and follow every order.'),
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
                <h1 class="kg-auth-title">{{ translate('Create your account') }}</h1>
                <p class="kg-auth-lead">{{ translate('It takes less than a minute.') }}</p>

                <form id="reg-form" class="form-default" role="form" action="{{ route('register') }}" method="POST">
                    @csrf

                    <!-- Name -->
                    <div class="form-group">
                        <label for="name" class="kg-label">{{ translate('Full Name') }}</label>
                        <input type="text" id="name" class="form-control{{ $errors->has('name') ? ' is-invalid' : '' }}" value="{{ old('name') }}" placeholder="{{ translate('Your name') }}" name="name" autocomplete="name" autofocus>
                        @if ($errors->has('name'))
                            <span class="invalid-feedback" role="alert">
                                <strong>{{ $errors->first('name') }}</strong>
                            </span>
                        @endif
                    </div>

                    <!-- Email or Phone -->
                    @if (addon_is_activated('otp_system'))
                        <div class="form-group phone-form-group mb-1">
                            <label for="phone-code" class="kg-label">{{ translate('Phone') }}</label>
                            <input type="tel" id="phone-code" class="form-control{{ $errors->has('phone') ? ' is-invalid' : '' }}" value="{{ old('phone') }}" placeholder="" name="phone" autocomplete="tel">
                        </div>

                        <input type="hidden" name="country_code" value="">

                        <div class="form-group email-form-group mb-1 d-none">
                            <label for="email" class="kg-label">{{ translate('Email') }}</label>
                            <input type="email" id="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email') }}" placeholder="{{ translate('you@example.com') }}" name="email" autocomplete="email">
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
                            <input type="email" id="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email') }}" placeholder="{{ translate('you@example.com') }}" name="email" autocomplete="email">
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
                            <input type="password" id="password" class="form-control{{ $errors->has('password') ? ' is-invalid' : '' }}" placeholder="{{ translate('Create a password') }}" name="password" autocomplete="new-password" aria-describedby="password-hint">
                            <i class="password-toggle las la-eye" role="button" tabindex="0" aria-label="{{ translate('Show password') }}"></i>
                        </div>
                        <span class="kg-auth-hint" id="password-hint">{{ translate('Password must contain at least 6 digits') }}</span>
                        @if ($errors->has('password'))
                            <span class="invalid-feedback d-block" role="alert">
                                <strong>{{ $errors->first('password') }}</strong>
                            </span>
                        @endif
                    </div>

                    <!-- Confirm password -->
                    <div class="form-group">
                        <label for="password_confirmation" class="kg-label">{{ translate('Confirm Password') }}</label>
                        <div class="position-relative">
                            <input type="password" id="password_confirmation" class="form-control" placeholder="{{ translate('Type it again') }}" name="password_confirmation" autocomplete="new-password">
                            <i class="password-toggle las la-eye" role="button" tabindex="0" aria-label="{{ translate('Show password') }}"></i>
                        </div>
                    </div>

                    <!-- Recaptcha -->
                    @if (get_setting('google_recaptcha') == 1)
                        <div class="form-group">
                            <div class="g-recaptcha" data-sitekey="{{ config('services.recaptcha.site_key') }}"></div>
                            @if ($errors->has('g-recaptcha-response'))
                                <span class="invalid-feedback d-block" role="alert">
                                    <strong>{{ $errors->first('g-recaptcha-response') }}</strong>
                                </span>
                            @endif
                        </div>
                    @endif

                    <!-- Terms and Conditions -->
                    <div class="kg-auth-terms">
                        <label class="aiz-checkbox">
                            <input type="checkbox" name="checkbox_example_1" required>
                            <span>{{ translate('By signing up you agree to our ') }} <a href="{{ route('terms') }}" target="_blank">{{ translate('terms and conditions.') }}</a></span>
                            <span class="aiz-square-check"></span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block kg-auth-submit">{{ translate('Create Account') }}</button>
                </form>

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
                    {{ translate('Already have an account?') }}
                    <a href="{{ route('user.login') }}" class="kg-auth-link ml-1">{{ translate('Log In') }}</a>
                </p>
            </div>
        </main>
    </div>
@endsection

@section('script')
    @if (get_setting('google_recaptcha') == 1)
        <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    @endif

    <script type="text/javascript">
        @if (get_setting('google_recaptcha') == 1)
        // reCAPTCHA must be completed before the form is submitted
        $(document).ready(function () {
            $("#reg-form").on("submit", function (evt) {
                if (grecaptcha.getResponse().length == 0) {
                    alert("{{ translate('Please verify you are human!') }}");
                    evt.preventDefault();
                    return false;
                }
            });
        });
        @endif
        // Keyboard support for the show/hide password icons
        $(document).on('keydown', '.password-toggle', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $(this).trigger('click'); }
        });
    </script>
@endsection
