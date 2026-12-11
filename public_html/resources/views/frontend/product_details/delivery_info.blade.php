{{-- Delivery, payment and returns facts. Every line comes from a store or product setting. --}}
@if ($detailedProduct->auction_product != 1 && $detailedProduct->digital == 0)
    @php
        $shippingType = get_setting('shipping_type');
        if ($shippingType == 'product_wise_shipping' && $detailedProduct->shipping_type == 'free') {
            $deliveryText = translate('Free delivery');
        } elseif ($shippingType == 'product_wise_shipping' && $detailedProduct->shipping_type == 'flat_rate' && $detailedProduct->shipping_cost > 0) {
            $deliveryText = translate('Delivery fee') . ': ' . single_price($detailedProduct->shipping_cost)
                . ($detailedProduct->is_quantity_multiplied == 1 ? ' (' . translate('per item') . ')' : '');
        } elseif ($shippingType == 'flat_rate' && get_setting('flat_rate_shipping_cost') > 0) {
            $deliveryText = translate('Delivery fee') . ': ' . single_price(get_setting('flat_rate_shipping_cost'));
        } else {
            $deliveryText = translate('Delivery fee is calculated at checkout');
        }

        $payments = [];
        if (get_setting('cash_payment') == 1 && $detailedProduct->cash_on_delivery == 1) {
            $payments[] = translate('Cash on delivery');
        }
        if (get_setting('chapa_payment') == 1) {
            $payments[] = 'Chapa';
        }
        if (get_setting('telebirr_payment') == 1) {
            $payments[] = 'Telebirr';
        }

        // say nothing about returns on stores whose products table has no such setting
        $refundAddon = addon_is_activated('refund_request')
            && array_key_exists('refundable', $detailedProduct->getAttributes());
        $refundDays = (int) get_setting('refund_request_time');
        $refundSticker = get_setting('refund_sticker');
    @endphp
    <ul class="kg-facts list-unstyled border rounded p-3 mb-3 fs-13">
        <li class="d-flex mb-2">
            <i class="las la-truck fs-20 text-primary mr-2" aria-hidden="true"></i>
            <span>
                {{ $deliveryText }}
                @if ($detailedProduct->est_shipping_days)
                    <br><span class="opacity-60">{{ translate('Estimate Shipping Time') }}: {{ $detailedProduct->est_shipping_days }} {{ translate('Days') }}</span>
                @endif
            </span>
        </li>
        @if (count($payments) > 0)
            <li class="d-flex mb-2">
                <i class="las la-wallet fs-20 text-primary mr-2" aria-hidden="true"></i>
                <span>{{ translate('Pay with') }}: {{ implode(', ', $payments) }}</span>
            </li>
        @endif
        @if ($refundAddon)
            <li class="d-flex">
                <i class="las la-undo-alt fs-20 text-primary mr-2" aria-hidden="true"></i>
                <span>
                    @if ($detailedProduct->refundable == 1)
                        {{ translate('Returns accepted') }}@if ($refundDays > 0) ({{ $refundDays }} {{ translate('Days') }})@endif.
                        <a href="{{ route('returnpolicy') }}" class="text-blue hov-text-primary" target="_blank">{{ translate('View Policy') }}</a>
                        @if ($refundSticker != null)
                            <br><img src="{{ uploaded_asset($refundSticker) }}" alt="" height="36" class="mt-2">
                        @endif
                    @else
                        {{ translate('This item cannot be returned') }}
                    @endif
                </span>
            </li>
        @endif
    </ul>
@endif
