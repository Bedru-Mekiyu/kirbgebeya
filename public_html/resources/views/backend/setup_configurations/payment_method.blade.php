    @extends('backend.layouts.app')

    @section('content')
        <div class="row">

            {{-- Paypal --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('Paypal Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            <input type="hidden" name="payment_method" value="paypal">
                            @csrf
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYPAL_CLIENT_ID">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Paypal Client Id') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="PAYPAL_CLIENT_ID"
                                        value="{{ config('services.paypal.client_id') }}"
                                        placeholder="{{ translate('Paypal Client ID') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYPAL_CLIENT_SECRET">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Paypal Client Secret') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="PAYPAL_CLIENT_SECRET"
                                        value="{{ config('services.paypal.client_secret') }}"
                                        placeholder="{{ translate('Paypal Client Secret') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Paypal Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="paypal_sandbox" type="checkbox"
                                            @if (get_setting('paypal_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            {{-- Chapa --}}
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0 h6">{{ translate('Chapa') }}</h5>
                </div>
                <div class="card-body">
                    <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                        @csrf
                        <input type="hidden" name="payment_method" value="chapa">
                        <input type="hidden" name="types[]" value="CHAPA_SECRET_KEY">
                        <div class="form-group row">
                            <div class="col-md-4">
                                <label class="col-from-label">{{ translate('Activate Chapa') }}</label>
                            </div>
                            <div class="col-md-8">
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input value="1" name="chapa_payment" type="checkbox" @if (get_setting('chapa_payment') == 1) checked @endif>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                        </div>
                        
                        <div class="form-group row">
                            <label class="col-md-4 col-form-label">{{translate('Chapa Secret Key')}}</label>
                            <div class="col-md-8">
                                <input type="text" class="form-control" name="CHAPA_SECRET_KEY"
                                        value="{{ config('services.chapa.secret') }}" placeholder="{{ translate('Chapa Secret Key') }}" required>
                            </div>
                        </div>
                        <div class="form-group mb-0 text-right">
                            <button type="submit" class="btn btn-sm btn-primary"> {{translate('Save')}}
            </button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Stripe --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('Stripe Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="stripe">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="STRIPE_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Stripe Key') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="STRIPE_KEY"
                                        value="{{ config('services.stripe.key') }}" placeholder="{{ translate('STRIPE KEY') }}"
                                        required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="STRIPE_SECRET">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Stripe Secret') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="STRIPE_SECRET"
                                        value="{{ config('services.stripe.secret') }}" placeholder="{{ translate('STRIPE SECRET') }}"
                                        required>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Bkash --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header ">
                        <h5 class="mb-0 h6">{{ translate('Bkash Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="bkash">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="BKASH_CHECKOUT_APP_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('BKASH CHECKOUT APP KEY') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="BKASH_CHECKOUT_APP_KEY"
                                        value="{{ config('services.bkash.app_key') }}"
                                        placeholder="{{ translate('BKASH CHECKOUT APP KEY') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="BKASH_CHECKOUT_APP_SECRET">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('BKASH CHECKOUT APP SECRET') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="BKASH_CHECKOUT_APP_SECRET"
                                        value="{{ config('services.bkash.app_secret') }}"
                                        placeholder="{{ translate('BKASH CHECKOUT APP SECRET') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="BKASH_CHECKOUT_USER_NAME">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('BKASH CHECKOUT USER NAME') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="BKASH_CHECKOUT_USER_NAME"
                                        value="{{ config('services.bkash.username') }}"
                                        placeholder="{{ translate('BKASH CHECKOUT USER NAME') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="BKASH_CHECKOUT_PASSWORD">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('BKASH CHECKOUT PASSWORD') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="BKASH_CHECKOUT_PASSWORD"
                                        value="{{ config('services.bkash.password') }}"
                                        placeholder="{{ translate('BKASH CHECKOUT PASSWORD') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Bkash Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="bkash_sandbox" type="checkbox"
                                            @if (get_setting('bkash_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Nagad --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('Nagad Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="nagad">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="NAGAD_MODE">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('NAGAD MODE') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="NAGAD_MODE"
                                        value="{{ config('nagad.sandbox_mode') }}" placeholder="{{ translate('NAGAD MODE') }}"
                                        required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="NAGAD_MERCHANT_ID">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('NAGAD MERCHANT ID') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="NAGAD_MERCHANT_ID"
                                        value="{{ config('nagad.merchant_id') }}"
                                        placeholder="{{ translate('NAGAD MERCHANT ID') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="NAGAD_MERCHANT_NUMBER">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('NAGAD MERCHANT NUMBER') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="NAGAD_MERCHANT_NUMBER"
                                        value="{{ config('nagad.merchant_number') }}"
                                        placeholder="{{ translate('NAGAD MERCHANT NUMBER') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="NAGAD_PG_PUBLIC_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('NAGAD PG PUBLIC KEY') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="NAGAD_PG_PUBLIC_KEY"
                                        value="{{ config('nagad.pg_public_key') }}"
                                        placeholder="{{ translate('NAGAD PG PUBLIC KEY') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="NAGAD_MERCHANT_PRIVATE_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('NAGAD MERCHANT PRIVATE KEY') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="NAGAD_MERCHANT_PRIVATE_KEY"
                                        value="{{ config('nagad.merchant_private_key') }}"
                                        placeholder="{{ translate('NAGAD MERCHANT PRIVATE KEY') }}" required>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Sslcommerz --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header ">
                        <h5 class="mb-0 h6">{{ translate('Sslcommerz Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="sslcommerz">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="SSLCZ_STORE_ID">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Sslcz Store Id') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="SSLCZ_STORE_ID"
                                        value="{{ config('services.sslcommerz.store_id') }}"
                                        placeholder="{{ translate('Sslcz Store Id') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="SSLCZ_STORE_PASSWD">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Sslcz store password') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="SSLCZ_STORE_PASSWD"
                                        value="{{ config('services.sslcommerz.store_pass') }}"
                                        placeholder="{{ translate('Sslcz store password') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Sslcommerz Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="sslcommerz_sandbox" type="checkbox"
                                            @if (get_setting('sslcommerz_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Aamarpay --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header ">
                        <h5 class="mb-0 h6">{{ translate('Aamarpay Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="aamarpay">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="AAMARPAY_STORE_ID">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Aamarpay Store Id') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="AAMARPAY_STORE_ID"
                                        value="{{ config('services.aamarpay.store_id') }}"
                                        placeholder="{{ translate('Aamarpay Store Id') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="AAMARPAY_SIGNATURE_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Aamarpay signature key') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="AAMARPAY_SIGNATURE_KEY"
                                        value="{{ config('services.aamarpay.signature_key') }}"
                                        placeholder="{{ translate('Aamarpay signature key') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Aamarpay Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="aamarpay_sandbox" type="checkbox"
                                            @if (get_setting('aamarpay_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Iyzico --}}
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6">{{ translate('Iyzico Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="iyzico">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="IYZICO_API_KEY">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('IYZICO_API_KEY') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="IYZICO_API_KEY"
                                        value="{{ config('services.iyzico.api_key') }}"
                                        placeholder="{{ translate('IYZICO API KEY') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="IYZICO_SECRET_KEY">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('IYZICO_SECRET_KEY') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="IYZICO_SECRET_KEY"
                                        value="{{ config('services.iyzico.secret_key') }}"
                                        placeholder="{{ translate('IYZICO SECRET KEY') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="IYZICO_CURRENCY_CODE">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('IYZICO CURRENCY CODE') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="IYZICO_CURRENCY_CODE"
                                        value="{{ config('services.iyzico.currency_code') }}"
                                        placeholder="{{ translate('IYZICO CURRENCY CODE') }}" required>
                                </div>
                            </div>

                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('IYZICO Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="iyzico_sandbox" type="checkbox"
                                            @if (get_setting('iyzico_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>

                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Instamojo --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('Instamojo Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="instamojo">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="IM_API_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('API KEY') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="IM_API_KEY"
                                        value="{{ config('services.instamojo.api_key') }}" placeholder="{{ translate('IM API KEY') }}"
                                        required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="IM_AUTH_TOKEN">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('AUTH TOKEN') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="IM_AUTH_TOKEN"
                                        value="{{ config('services.instamojo.auth_token') }}"
                                        placeholder="{{ translate('IM AUTH TOKEN') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Instamojo Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="instamojo_sandbox" type="checkbox"
                                            @if (get_setting('instamojo_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- PayStack --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('PayStack Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="paystack">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYSTACK_PUBLIC_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('PUBLIC KEY') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="PAYSTACK_PUBLIC_KEY"
                                        value="{{ config('paystack.publicKey') }}"
                                        placeholder="{{ translate('PUBLIC KEY') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYSTACK_SECRET_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('SECRET KEY') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="PAYSTACK_SECRET_KEY"
                                        value="{{ config('services.paystack.secret_key') }}"
                                        placeholder="{{ translate('SECRET KEY') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="MERCHANT_EMAIL">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('MERCHANT EMAIL') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="MERCHANT_EMAIL"
                                        value="{{ config('paystack.merchantEmail') }}"
                                        placeholder="{{ translate('MERCHANT EMAIL') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYSTACK_CURRENCY_CODE">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('PAYSTACK CURRENCY CODE') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="PAYSTACK_CURRENCY_CODE"
                                        value="{{ config('services.paystack.currency_code') }}"
                                        placeholder="{{ translate('PAYSTACK CURRENCY CODE') }}" required>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Payhere --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('Payhere Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="payhere">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYHERE_MERCHANT_ID">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('PAYHERE MERCHANT ID') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="PAYHERE_MERCHANT_ID"
                                        value="{{ config('services.payhere.merchant_id') }}"
                                        placeholder="{{ translate('PAYHERE MERCHANT ID') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYHERE_SECRET">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('PAYHERE SECRET') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="PAYHERE_SECRET"
                                        value="{{ config('services.payhere.secret') }}"
                                        placeholder="{{ translate('PAYHERE SECRET') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYHERE_CURRENCY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('PAYHERE CURRENCY') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="PAYHERE_CURRENCY"
                                        value="{{ config('services.payhere.currency') }}"
                                        placeholder="{{ translate('PAYHERE CURRENCY') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Payhere Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="payhere_sandbox" type="checkbox"
                                            @if (get_setting('payhere_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Ngenius --}}
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6">{{ translate('Ngenius Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="ngenius">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="NGENIUS_OUTLET_ID">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('NGENIUS OUTLET ID') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="NGENIUS_OUTLET_ID"
                                        value="{{ config('services.ngenius.outlet_id') }}"
                                        placeholder="{{ translate('NGENIUS OUTLET ID') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="NGENIUS_API_KEY">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('NGENIUS API KEY') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="NGENIUS_API_KEY"
                                        value="{{ config('services.ngenius.api_key') }}"
                                        placeholder="{{ translate('NGENIUS API KEY') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="NGENIUS_CURRENCY">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('NGENIUS CURRENCY') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="NGENIUS_CURRENCY"
                                        value="{{ config('services.ngenius.currency') }}"
                                        placeholder="{{ translate('NGENIUS CURRENCY') }}" required>
                                    <br>
                                    <div class="alert alert-primary" role="alert">
                                        Currency must be <b>AED</b> or <b>USD</b> or <b>EUR</b><br>
                                        If kept empty, <b>AED</b> will be used automatically
                                    </div>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- VoguePay --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('VoguePay Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="voguepay">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="VOGUE_MERCHANT_ID">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('MERCHANT ID') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="VOGUE_MERCHANT_ID"
                                        value="{{ config('services.voguepay.merchant_id') }}"
                                        placeholder="{{ translate('MERCHANT ID') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="voguepay_sandbox" type="checkbox"
                                            @if (get_setting('voguepay_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- RazorPay --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('RazorPay Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="razorpay">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="RAZOR_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('RAZOR KEY') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="RAZOR_KEY"
                                        value="{{ config('services.razorpay.key') }}" placeholder="{{ translate('RAZOR KEY') }}"
                                        required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="RAZOR_SECRET">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('RAZOR SECRET') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="RAZOR_SECRET"
                                        value="{{ config('services.razorpay.secret') }}"
                                        placeholder="{{ translate('RAZOR SECRET') }}" required>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Authorize Net --}}
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6">{{ translate('Authorize Net') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="authorizenet">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="MERCHANT_LOGIN_ID">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('MERCHANT_LOGIN_ID') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="MERCHANT_LOGIN_ID"
                                        value="{{ config('services.authorizenet.login_id') }}"
                                        placeholder="{{ translate('MERCHANT LOGIN ID') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="MERCHANT_TRANSACTION_KEY">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('MERCHANT_TRANSACTION_KEY') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="MERCHANT_TRANSACTION_KEY"
                                        value="{{ config('services.authorizenet.transaction_key') }}"
                                        placeholder="{{ translate('MERCHANT TRANSACTION KEY') }}" required>
                                </div>
                            </div>

                            <div class="form-group row">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Authorize Net Sandbox Mode') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <label class="aiz-switch aiz-switch-success mb-0">
                                        <input value="1" name="authorizenet_sandbox" type="checkbox"
                                            @if (get_setting('authorizenet_sandbox') == 1) checked @endif>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>

                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Payku --}}
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6">{{ translate('Payku') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="payku">
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYKU_BASE_URL">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('PAYKU_BASE_URL') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="PAYKU_BASE_URL"
                                        value="{{ config('laravel-payku.base_url') }}"
                                        placeholder="{{ translate('PAYKU_BASE_URL') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYKU_PUBLIC_TOKEN">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('PAYKU_PUBLIC_TOKEN') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="PAYKU_PUBLIC_TOKEN"
                                        value="{{ config('laravel-payku.public_token') }}"
                                        placeholder="{{ translate('PAYKU_PUBLIC_TOKEN') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYKU_PRIVATE_TOKEN">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('PAYKU_PRIVATE_TOKEN') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="PAYKU_PRIVATE_TOKEN"
                                        value="{{ config('laravel-payku.private_token') }}"
                                        placeholder="{{ translate('PAYKU_PRIVATE_TOKEN') }}" required>
                                </div>
                            </div>

                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Mercadopago --}}
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6 ">{{ translate('Mercadopago Credential') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            <input type="hidden" name="payment_method" value="paypal">
                            @csrf
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="MERCADOPAGO_KEY">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Mercadopago Key') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="MERCADOPAGO_KEY"
                                        value="{{ config('mercadopago.key') }}"
                                        placeholder="{{ translate('Mercadopago Key') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="MERCADOPAGO_ACCESS">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Mercadopago Access') }}</label>
                                </div>
                                <div class="col-md-8">
                                    <input type="text" class="form-control" name="MERCADOPAGO_ACCESS"
                                        value="{{ config('mercadopago.access') }}"
                                        placeholder="{{ translate('Mercadopago Access') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="MERCADOPAGO_CURRENCY">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('MERCADOPAGO CURRENCY') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="MERCADOPAGO_CURRENCY"
                                        value="{{ config('mercadopago.currency') }}"
                                        placeholder="{{ translate('MERCADOPAGO CURRENCY') }}" required>
                                    <br>
                                    <div class="alert alert-primary" role="alert">
                                        Currency must be <b>es-AR</b> or <b>es-CL</b> or <b>es-CO</b> or <b>es-MX</b> or
                                        <b>es-VE</b> or <b>es-UY</b> or <b>es-PE</b> or <b>pt-BR</b><br>
                                        If kept empty, <b>en-US</b> will be used automatically
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Paymob --}}
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6">{{ translate('Paymob') }}</h5>
                    </div>
                    <div class="card-body">
                        <form class="form-horizontal" action="{{ route('payment_method.update') }}" method="POST">
                            @csrf
                            <input type="hidden" name="payment_method" value="paymob">

                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYMOB_API_KEY">
                                <div class="col-lg-4">
                                    <label class="col-from-label">{{ translate('Paymob API Key') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="PAYMOB_API_KEY"
                                        value="{{ config('services.paymob.api_key') }}"
                                        placeholder="{{ translate('Paymob API Key') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYMOB_IFRAME_ID">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Paymob Iframe ID') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="PAYMOB_IFRAME_ID"
                                        value="{{ config('services.paymob.iframe_id') }}"
                                        placeholder="{{ translate('Paymob Iframe ID') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYMOB_INTEGRATION_ID">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Paymob Integration ID') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="PAYMOB_INTEGRATION_ID"
                                        value="{{ config('services.paymob.integration_id') }}"
                                        placeholder="{{ translate('Paymob Integration ID') }}" required>
                                </div>
                            </div>
                            <div class="form-group row">
                                <input type="hidden" name="types[]" value="PAYMOB_HMAC">
                                <div class="col-md-4">
                                    <label class="col-from-label">{{ translate('Paymob HMAC') }}</label>
                                </div>
                                <div class="col-lg-8">
                                    <input type="text" class="form-control" name="PAYMOB_HMAC"
                                        value="{{ config('services.paymob.hmac') }}"
                                        placeholder="{{ translate('Paymob HMAC') }}" required>
                                </div>
                            </div>
                            <div class="form-group mb-0 text-right">
                                <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        </div>
    @endsection
