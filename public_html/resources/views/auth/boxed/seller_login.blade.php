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
        <!-- Brand panel (desktop): admin "seller login page image" if set, otherwise the product mosaic -->
        @include('auth.boxed.partials.kg_auth_panel', [
            'panel_image_setting' => 'seller_login_page_image',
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
                <h1 class="kg-auth-title">{{ translate('Seller log in') }}</h1>
                <p class="kg-auth-lead">{{ translate('Log in to manage your shop, products and orders.') }}</p>

                <form class="form-default" role="form" action="{{ route('login') }}" method="POST">
                    @csrf

                    <div class="form-group">
                        <label for="email" class="kg-label">{{ translate('Email') }}</label>
                        <input type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email') }}" placeholder="{{ translate('you@example.com') }}" name="email" id="email" autocomplete="email" autofocus>
                        @if ($errors->has('email'))
                            <span class="invalid-feedback" role="alert">
                                <strong>{{ $errors->first('email') }}</strong>
                            </span>
                        @endif
                    </div>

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
                                    <td>{{ translate('Seller Account')}}</td>
                                    <td class="text-center">
                                        <button class="btn btn-info btn-sm" onclick="autoFillSeller()">{{ translate('Copy credentials') }}</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif

                <p class="kg-auth-switch">
                    {{ translate('Not selling yet?') }}
                    <a href="{{ route('shops.create') }}" class="kg-auth-link ml-1">{{ translate('Open your shop') }}</a>
                </p>
            </div>
        </main>
    </div>
@endsection

@section('script')
    <script>
        function autoFillSeller(){
            $('#email').val('seller@example.com');
            $('#password').val('123456');
        }
        // Keyboard support for the show/hide password icon
        $(document).on('keydown', '.password-toggle', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $(this).trigger('click'); }
        });
    </script>
@endsection
