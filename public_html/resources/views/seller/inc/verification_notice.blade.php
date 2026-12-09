{{--
    Tells a seller whose shop is not verified yet why customers can't see their products
    (unverified shops' products are hidden from the storefront) and what to do about it.
--}}
@php $kg_shop = Auth::user()->shop; @endphp
@if ($kg_shop && $kg_shop->verification_status == 0)
    <div class="kg-verify-notice mb-4" role="status">
        <div class="kg-verify-notice__icon" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 3l7 3v6c0 4.5-3 7.7-7 9-4-1.3-7-4.5-7-9V6l7-3z" />
                <path d="M12 8v4M12 16h.01" />
            </svg>
        </div>
        <div class="kg-verify-notice__text">
            @if ($kg_shop->verification_info == null)
                <strong>{{ translate('Your shop is not verified yet') }}</strong>
                <span>{{ translate('Customers can not see your products until your shop is verified. Send your details to get started.') }}</span>
            @else
                <strong>{{ translate('We are reviewing your shop') }}</strong>
                <span>{{ translate('Your products will be visible to customers as soon as your shop is approved.') }}</span>
            @endif
        </div>
        @if ($kg_shop->verification_info == null)
            <a href="{{ route('seller.shop.verify') }}" class="btn btn-primary btn-sm kg-verify-notice__btn">
                {{ translate('Verify your shop') }}
            </a>
        @endif
    </div>
@endif
