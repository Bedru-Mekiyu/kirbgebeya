@php
    $header_logo = get_setting('header_logo');
    $logo_src = $header_logo ? uploaded_asset($header_logo) : static_asset('assets/img/logo.png');
    $site_name = get_setting('website_name') ?: config('app.name');
@endphp

<div class="kg-auth">
    <!-- Brand panel (desktop): admin "forgot password page image" if set, otherwise the product mosaic -->
    @include('auth.boxed.partials.kg_auth_panel', [
        'panel_image_setting' => 'forgot_password_page_image',
        'panel_title' => translate('Your neighbourhood market, online.'),
        'panel_sub' => translate('Groceries, electronics, fashion and more from sellers near you, in one place.'),
    ])

    <!-- Form column -->
    <main class="kg-auth-main">
        <a href="{{ route('user.login') }}" class="kg-auth-back">
            <i class="las la-arrow-left"></i>{{ translate('Back to log in') }}
        </a>

        <div class="kg-auth-form">
            <a href="{{ route('home') }}" aria-label="{{ $site_name }}">
                <img src="{{ $logo_src }}" alt="{{ $site_name }}" class="kg-auth-logo">
            </a>
            <h1 class="kg-auth-title">{{ translate('Forgot your password?') }}</h1>
            <p class="kg-auth-lead">
                {{ addon_is_activated('otp_system')
                    ? translate('Enter the phone number or email on your account and we will send you a code to reset your password.')
                    : translate('Enter the email on your account and we will send you a code to reset your password.') }}
            </p>

            <form class="form-default" role="form" action="{{ route('password.email') }}" method="POST">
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
                            <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('email') }}</strong></span>
                        @endif
                    </div>

                    <div class="form-group text-right">
                        <button class="btn btn-link p-0 kg-auth-link fs-13" type="button" onclick="toggleEmailPhone(this)">{{ translate('Use Email Instead') }}</button>
                    </div>
                @else
                    <div class="form-group">
                        <label for="email" class="kg-label">{{ translate('Email') }}</label>
                        <input type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email') }}" placeholder="{{ translate('you@example.com') }}" name="email" id="email" autocomplete="email" required autofocus>
                        @if ($errors->has('email'))
                            <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('email') }}</strong></span>
                        @endif
                    </div>
                @endif

                <button type="submit" class="btn btn-primary btn-block kg-auth-submit mt-2">{{ translate('Send reset code') }}</button>
            </form>

            <p class="kg-auth-switch">
                {{ translate('Remembered it?') }}
                <a href="{{ route('user.login') }}" class="kg-auth-link ml-1">{{ translate('Log in') }}</a>
            </p>
        </div>
    </main>
</div>
