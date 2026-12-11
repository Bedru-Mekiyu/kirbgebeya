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
        <!-- Brand panel (desktop): admin "password reset page image" if set, otherwise the product mosaic -->
        @include('auth.boxed.partials.kg_auth_panel', [
            'panel_image_setting' => 'password_reset_page_image',
            'panel_title' => translate('Your neighbourhood market, online.'),
            'panel_sub' => translate('Groceries, electronics, fashion and more from sellers near you, in one place.'),
        ])

        <!-- Message column -->
        <main class="kg-auth-main">
            <a href="{{ route('home') }}" class="kg-auth-back">
                <i class="las la-arrow-left"></i>{{ translate('Back to store') }}
            </a>

            <div class="kg-auth-form">
                <a href="{{ route('home') }}" aria-label="{{ $site_name }}">
                    <img src="{{ $logo_src }}" alt="{{ $site_name }}" class="kg-auth-logo">
                </a>
                <h1 class="kg-auth-title">{{ translate('Verify Your Email Address') }}</h1>
                <p class="kg-auth-lead">{{ translate('Before proceeding, please check your email for a verification link. If you did not receive the email.') }}</p>

                @if (session('resent'))
                    <div class="alert alert-success" role="alert">
                        {{ translate('A fresh verification link has been sent to your email address.') }}
                    </div>
                @endif

                <a href="{{ route('verification.resend') }}" class="btn btn-primary btn-block kg-auth-submit d-flex align-items-center justify-content-center">{{ translate('Click here to request another') }}</a>

                <p class="text-center mt-3 mb-0">
                    <a href="{{ route('logout') }}">{{ translate('Log out') }}</a>
                </p>
            </div>
        </main>
    </div>
@endsection
