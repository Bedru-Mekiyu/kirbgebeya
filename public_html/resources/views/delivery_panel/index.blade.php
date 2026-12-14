@extends('frontend.layouts.app')

@section('content')
    <div class="container py-4">
        <h1 class="fs-20 fw-700">{{ translate('My deliveries') }}</h1>
        <div class="row">
            <div class="col-6"><div class="border p-3 mb-3"><div class="text-secondary">{{ translate('Cash to hand in') }}</div><div class="fs-20 fw-700">{{ single_price(optional($balance)->total_collection ?? 0) }}</div></div></div>
            <div class="col-6"><div class="border p-3 mb-3"><div class="text-secondary">{{ translate('Pay owed to you') }}</div><div class="fs-20 fw-700">{{ single_price(optional($balance)->total_earning ?? 0) }}</div></div></div>
        </div>

        @foreach ([['To deliver', $open, 'No orders waiting'], ['Delivered', $done, 'Nothing delivered yet']] as [$title, $orders, $empty])
            <h2 class="fs-16 fw-700 mt-3">{{ translate($title) }}</h2>
            <div class="list-group mb-3">
                @forelse ($orders as $order)
                    @php $address = json_decode($order->shipping_address); @endphp
                    <a class="list-group-item list-group-item-action" href="{{ route('delivery.show', $order->id) }}">
                        <div class="d-flex justify-content-between">
                            <strong>{{ $order->code }}</strong>
                            <span class="badge badge-inline badge-info">{{ translate(ucfirst(str_replace('_', ' ', $order->delivery_status))) }}</span>
                        </div>
                        <div>{{ $address->name ?? '' }}, {{ $address->address ?? '' }}, {{ $address->city ?? '' }}</div>
                    </a>
                @empty
                    <div class="list-group-item text-secondary">{{ translate($empty) }}</div>
                @endforelse
            </div>
        @endforeach

        <a href="{{ route('logout') }}" class="btn btn-soft-secondary">{{ translate('Logout') }}</a>
    </div>
@endsection
