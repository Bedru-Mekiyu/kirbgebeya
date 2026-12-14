@extends('frontend.layouts.app')

@section('content')
    @php $address = json_decode($order->shipping_address); @endphp
    <div class="container py-4">
        <a href="{{ route('delivery.index') }}">&larr; {{ translate('My deliveries') }}</a>
        <h1 class="fs-20 fw-700 mt-2">{{ $order->code }}
            <span class="badge badge-inline badge-info">{{ translate(ucfirst(str_replace('_', ' ', $order->delivery_status))) }}</span>
        </h1>

        <div class="border p-3 mb-3">
            <h2 class="fs-14 fw-700">{{ translate('Customer') }}</h2>
            <div>{{ $address->name ?? '' }}</div>
            <div>{{ $address->address ?? '' }}, {{ $address->city ?? '' }}</div>
            <a class="btn btn-primary btn-sm mt-2" href="tel:{{ $address->phone ?? '' }}">{{ translate('Call') }} {{ $address->phone ?? '' }}</a>
        </div>

        @if ($shop)
            <div class="border p-3 mb-3">
                <h2 class="fs-14 fw-700">{{ translate('Pick up from') }}</h2>
                <div>{{ $shop->name }}</div>
                <div>{{ $shop->address }}</div>
                @if ($shop->phone)<a href="tel:{{ $shop->phone }}">{{ $shop->phone }}</a>@endif
            </div>
        @endif

        <div class="border p-3 mb-3">
            <h2 class="fs-14 fw-700">{{ translate('Items') }}</h2>
            @foreach ($order->orderDetails as $detail)
                <div>{{ $detail->quantity }} &times; {{ optional($detail->product)->getTranslation('name') }} {{ $detail->variation }}</div>
            @endforeach
            <hr>
            @if ($order->payment_type == 'cash_on_delivery' && $order->payment_status != 'paid')
                <div class="fw-700">{{ translate('Collect from customer') }}: {{ single_price($order->grand_total) }}</div>
            @else
                <div>{{ $order->payment_status == 'paid' ? translate('Already paid, collect nothing') : translate('Payment not by cash, collect nothing') }}</div>
            @endif
        </div>

        @foreach ($next as $status)
            <form action="{{ route('delivery.status', $order->id) }}" method="POST" class="mb-2"
                @if ($status == 'delivered') onsubmit="return confirm('{{ translate('Mark this order as delivered? This cannot be undone.') }}')" @endif>
                @csrf
                <input type="hidden" name="status" value="{{ $status }}">
                <button type="submit" class="btn btn-block {{ $status == 'delivered' ? 'btn-success' : 'btn-soft-primary' }}">
                    {{ translate(['picked_up' => 'I picked it up', 'on_the_way' => 'I am on the way', 'delivered' => 'Delivered'][$status]) }}
                </button>
            </form>
        @endforeach

        @if ($next)
            @if ($order->cancel_request)
                <div class="alert alert-warning">{{ translate('You asked the store to take this order back.') }}</div>
            @else
                <form action="{{ route('delivery.cancel_request', $order->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-block btn-soft-danger">{{ translate('I cannot deliver this') }}</button>
                </form>
            @endif
        @endif
    </div>
@endsection
