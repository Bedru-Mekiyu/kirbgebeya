@extends('backend.layouts.app')

@section('content')
<div class="aiz-titlebar text-left mt-2 mb-3">
    <div class="row align-items-center">
        <div class="col-md-6">
            <h1 class="h3">{{ translate('All Delivery Boys') }}</h1>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0 h6">{{ translate('Delivery Boys') }}</h5>
    </div>
    <div class="card-body">
        <table class="table aiz-table mb-0">
            <thead>
                <tr>
                    <th>#</th>
                    <th>{{ translate('Name') }}</th>
                    <th>{{ translate('Email') }}</th>
                    <th>{{ translate('Phone') }}</th>
                    <th>{{ translate('Earning') }}</th>
                    <th>{{ translate('Collection') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($delivery_boys as $key => $delivery_boy)
                    @if ($delivery_boy->user != null)
                        <tr>
                            <td>{{ ($key+1) + ($delivery_boys->currentPage() - 1)*$delivery_boys->perPage() }}</td>
                            <td>{{ $delivery_boy->user->name }}</td>
                            <td>{{ $delivery_boy->user->email }}</td>
                            <td>{{ $delivery_boy->user->phone }}</td>
                            <td>{{ single_price($delivery_boy->total_earning) }}</td>
                            <td>{{ single_price($delivery_boy->total_collection) }}</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
        <div class="aiz-pagination">
            {{ $delivery_boys->appends(request()->input())->links() }}
        </div>
    </div>
</div>
@endsection
