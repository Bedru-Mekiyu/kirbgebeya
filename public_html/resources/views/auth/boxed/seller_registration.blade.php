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
        <!-- Brand panel (desktop): admin "seller register page image" if set, otherwise the product mosaic -->
        @include('auth.boxed.partials.kg_auth_panel', [
            'panel_image_setting' => 'seller_register_page_image',
            'panel_title' => translate('Sell to shoppers near you.'),
            'panel_sub' => translate('Open your shop, list your products and manage every order from one seller dashboard.'),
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
                <h1 class="kg-auth-title">{{ translate('Open your shop') }}</h1>
                <p class="kg-auth-lead">{{ translate('Create your seller account and tell us about your shop.') }}</p>

                <form id="reg-form" class="form-default" role="form" action="{{ route('shops.store') }}" method="POST">
                    @csrf

                    <fieldset class="kg-auth-fieldset">
                        <legend>{{ translate('Your details') }}</legend>

                        <div class="form-group">
                            <label for="name" class="kg-label">{{ translate('Full Name') }}</label>
                            <input type="text" id="name" class="form-control{{ $errors->has('name') ? ' is-invalid' : '' }}" value="{{ old('name') }}" placeholder="{{ translate('Your name') }}" name="name" autocomplete="name" required autofocus>
                            @if ($errors->has('name'))
                                <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('name') }}</strong></span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="email" class="kg-label">{{ translate('Email') }}</label>
                            <input type="email" id="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email') }}" placeholder="{{ translate('you@example.com') }}" name="email" autocomplete="email" required>
                            @if ($errors->has('email'))
                                <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('email') }}</strong></span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="password" class="kg-label">{{ translate('Password') }}</label>
                            <div class="position-relative">
                                <input type="password" id="password" class="form-control{{ $errors->has('password') ? ' is-invalid' : '' }}" placeholder="{{ translate('Create a password') }}" name="password" autocomplete="new-password" aria-describedby="password-hint" required>
                                <i class="password-toggle las la-eye" role="button" tabindex="0" aria-label="{{ translate('Show password') }}"></i>
                            </div>
                            <span class="kg-auth-hint" id="password-hint">{{ translate('Password must contain at least 6 digits') }}</span>
                            @if ($errors->has('password'))
                                <span class="invalid-feedback d-block" role="alert"><strong>{{ $errors->first('password') }}</strong></span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="password_confirmation" class="kg-label">{{ translate('Confirm Password') }}</label>
                            <div class="position-relative">
                                <input type="password" id="password_confirmation" class="form-control" placeholder="{{ translate('Type it again') }}" name="password_confirmation" autocomplete="new-password" required>
                                <i class="password-toggle las la-eye" role="button" tabindex="0" aria-label="{{ translate('Show password') }}"></i>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset class="kg-auth-fieldset">
                        <legend>{{ translate('Your shop') }}</legend>

                        <div class="form-group">
                            <label for="shop_name" class="kg-label">{{ translate('Shop Name') }}</label>
                            <input type="text" id="shop_name" class="form-control{{ $errors->has('shop_name') ? ' is-invalid' : '' }}" value="{{ old('shop_name') }}" placeholder="{{ translate('As shoppers will see it') }}" name="shop_name" autocomplete="organization" required>
                            @if ($errors->has('shop_name'))
                                <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('shop_name') }}</strong></span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="address" class="kg-label">{{ translate('Shop Address') }}</label>
                            <input type="text" id="address" class="form-control{{ $errors->has('address') ? ' is-invalid' : '' }}" value="{{ old('address') }}" placeholder="{{ translate('Area, street or landmark') }}" name="address" autocomplete="street-address" required>
                            @if ($errors->has('address'))
                                <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('address') }}</strong></span>
                            @endif
                        </div>
                    </fieldset>

                    <!-- Recaptcha -->
                    @if (get_setting('google_recaptcha') == 1)
                        <div class="form-group">
                            <div class="g-recaptcha" data-sitekey="{{ config('services.recaptcha.site_key') }}"></div>
                            @if ($errors->has('g-recaptcha-response'))
                                <span class="invalid-feedback d-block" role="alert"><strong>{{ $errors->first('g-recaptcha-response') }}</strong></span>
                            @endif
                        </div>
                    @endif

                    <button type="submit" class="btn btn-primary btn-block kg-auth-submit mt-2">{{ translate('Register Your Shop') }}</button>
                </form>

                <p class="kg-auth-switch">
                    {{ translate('Already selling with us?') }}
                    <a href="{{ route('seller.login') }}" class="kg-auth-link ml-1">{{ translate('Log In') }}</a>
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
