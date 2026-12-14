@extends('backend.layouts.app')

@section('content')
    <div class="aiz-titlebar text-left mt-2 mb-3">
        <a href="{{ route('delivery-staff.index') }}">&larr; {{ translate('Delivery Staff') }}</a>
        <h1 class="h3">{{ $driver->name }} @if ($driver->banned)<span class="badge badge-inline badge-danger">{{ translate('Blocked') }}</span>@endif</h1>
    </div>
    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="row">
        @foreach ([['collect', 'Cash to hand in', $balance->total_collection, 'Record cash received'], ['pay', 'Pay owed', $balance->total_earning, 'Record payment made']] as [$action, $title, $amount, $button])
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <div class="text-muted">{{ translate($title) }}</div>
                        <div class="h3">{{ single_price($amount) }}</div>
                        <form action="{{ route('delivery-staff.' . $action, $driver->id) }}" method="POST">
                            @csrf
                            <label for="{{ $action }}">{{ translate('Amount') }}</label>
                            <input type="number" step="0.01" min="0.01" max="{{ $amount }}" class="form-control mb-2" id="{{ $action }}" name="amount" required>
                            <button type="submit" class="btn btn-primary btn-sm" @disabled($amount <= 0)>{{ translate($button) }}</button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach

        <div class="col-md-4">
            <div class="card">
                <div class="card-body">
                    <form action="{{ route('delivery-staff.update', $driver->id) }}" method="POST" autocomplete="off">
                        @csrf
                        <label for="name">{{ translate('Name') }}</label>
                        <input type="text" class="form-control mb-2" id="name" name="name" value="{{ $driver->name }}" required>
                        <label for="phone">{{ translate('Phone') }}</label>
                        <input type="tel" class="form-control mb-2" id="phone" name="phone" value="{{ $driver->phone }}" required>
                        <label for="email">{{ translate('Email') }}</label>
                        <input type="email" class="form-control mb-2" id="email" name="email" value="{{ $driver->email }}" required>
                        <label for="password">{{ translate('New password (leave empty to keep)') }}</label>
                        <input type="password" class="form-control mb-2" id="password" name="password" autocomplete="new-password">
                        <button type="submit" class="btn btn-primary btn-sm">{{ translate('Save') }}</button>
                    </form>
                    <form action="{{ route('delivery-staff.ban', $driver->id) }}" method="POST" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-soft-danger btn-sm">{{ translate($driver->banned ? 'Unblock' : 'Block') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="mb-0 h6">{{ translate('Deliveries') }}</h5></div>
        <div class="card-body table-responsive">
            <table class="table mb-0">
                <thead><tr><th>{{ translate('Order') }}</th><th>{{ translate('Cash taken') }}</th><th>{{ translate('Pay earned') }}</th><th>{{ translate('Date') }}</th></tr></thead>
                <tbody>
                    @forelse ($deliveries as $row)
                        <tr>
                            <td><a href="{{ route('all_orders.show', encrypt($row->order_id)) }}">{{ $row->code }}</a></td>
                            <td>{{ single_price($row->collection) }}</td>
                            <td>{{ single_price($row->earning) }}</td>
                            <td>{{ $row->created_at }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted">{{ translate('Nothing delivered yet') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="row">
        @foreach ([['Cash received', $collections, 'collection_amount'], ['Payments made', $payments, 'payment']] as [$title, $rows, $column])
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0 h6">{{ translate($title) }}</h5></div>
                    <div class="card-body">
                        <table class="table mb-0">
                            @forelse ($rows as $row)
                                <tr><td>{{ $row->created_at }}</td><td class="text-right">{{ single_price($row->$column) }}</td></tr>
                            @empty
                                <tr><td class="text-center text-muted">{{ translate('None yet') }}</td></tr>
                            @endforelse
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
