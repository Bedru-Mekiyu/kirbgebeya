@extends('auth.layouts.authentication')

@section('css')
    @include('auth.boxed.partials.kg_auth_styles')
@endsection

@section('content')
    @php
        $header_logo = get_setting('header_logo');
        $logo_src = $header_logo ? uploaded_asset($header_logo) : static_asset('assets/img/logo.png');
        $site_name = get_setting('website_name') ?: config('app.name');
        // Shown right after "Send reset code", so the email the person just typed is still in the request
        $reset_email = $email ?? old('email', request('email'));
    @endphp

    <div class="kg-auth">
        <!-- Brand panel (desktop): admin "password reset page image" if set, otherwise the product mosaic -->
        @include('auth.boxed.partials.kg_auth_panel', [
            'panel_image_setting' => 'password_reset_page_image',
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
                <h1 class="kg-auth-title">{{ translate('Set a new password') }}</h1>
                <p class="kg-auth-lead">{{ translate('We sent a 6-digit code to your email. Enter it below with your new password.') }}</p>

                <form class="form-default" role="form" action="{{ route('password.update') }}" method="POST">
                    @csrf

                    <div class="form-group">
                        <label for="email" class="kg-label">{{ translate('Email') }}</label>
                        <input id="email" type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" name="email" value="{{ $reset_email }}" placeholder="{{ translate('you@example.com') }}" autocomplete="email" required @if (!$reset_email) autofocus @endif>
                        @if ($errors->has('email'))
                            <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('email') }}</strong></span>
                        @endif
                    </div>

                    <div class="form-group">
                        <label for="code" class="kg-label">{{ translate('Reset code') }}</label>
                        <input id="code" type="text" class="form-control{{ $errors->has('code') ? ' is-invalid' : '' }}" name="code" value="{{ old('code') }}" placeholder="{{ translate('6-digit code') }}" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required @if ($reset_email) autofocus @endif>
                        @if ($errors->has('code'))
                            <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('code') }}</strong></span>
                        @endif
                    </div>

                    <div class="form-group">
                        <label for="password" class="kg-label">{{ translate('New Password') }}</label>
                        <div class="position-relative">
                            <input id="password" type="password" class="form-control{{ $errors->has('password') ? ' is-invalid' : '' }}" name="password" placeholder="{{ translate('Create a password') }}" autocomplete="new-password" aria-describedby="password-hint" required>
                            <i class="password-toggle las la-eye" role="button" tabindex="0" aria-label="{{ translate('Show password') }}"></i>
                        </div>
                        <span class="kg-auth-hint" id="password-hint">{{ translate('Password must contain at least 6 digits') }}</span>
                        @if ($errors->has('password'))
                            <span class="invalid-feedback d-block" role="alert"><strong>{{ $errors->first('password') }}</strong></span>
                        @endif
                    </div>

                    <div class="form-group">
                        <label for="password-confirm" class="kg-label">{{ translate('Confirm new password') }}</label>
                        <div class="position-relative">
                            <input id="password-confirm" type="password" class="form-control" name="password_confirmation" placeholder="{{ translate('Type it again') }}" autocomplete="new-password" required>
                            <i class="password-toggle las la-eye" role="button" tabindex="0" aria-label="{{ translate('Show password') }}"></i>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block kg-auth-submit mt-2">{{ translate('Reset Password') }}</button>
                </form>

                <p class="kg-auth-switch">
                    {{ translate('No code yet?') }}
                    <a href="{{ route('password.request') }}" class="kg-auth-link ml-1">{{ translate('Send it again') }}</a>
                </p>
            </div>
        </main>
    </div>
@endsection

@section('script')
    <script>
        // Keyboard support for the show/hide password icons
        $(document).on('keydown', '.password-toggle', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $(this).trigger('click'); }
        });
    </script>
@endsection
