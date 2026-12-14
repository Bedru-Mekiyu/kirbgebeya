@extends('backend.layouts.app')

@section('content')
    <div class="aiz-titlebar text-left mt-2 mb-3">
        <h1 class="h3">{{ translate('Delivery Staff') }}</h1>
    </div>
    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="row">
        <div class="col-lg-8">
            @if ($cancelRequests->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h5 class="mb-0 h6">{{ translate('Orders a driver asked to give back') }}</h5></div>
                    <div class="card-body">
                        <table class="table mb-0">
                            @foreach ($cancelRequests as $order)
                                <tr>
                                    <td><a href="{{ route('all_orders.show', encrypt($order->id)) }}">{{ $order->code }}</a></td>
                                    <td>{{ optional($order->delivery_boy)->name }}</td>
                                    <td>{{ $order->cancel_request_at }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h5 class="mb-0 h6">{{ translate('People') }}</h5></div>
                <div class="card-body table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>{{ translate('Name') }}</th>
                                <th>{{ translate('Phone') }}</th>
                                <th>{{ translate('Cash to hand in') }}</th>
                                <th>{{ translate('Pay owed') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($drivers as $driver)
                                <tr>
                                    <td>{{ $driver->name }} @if ($driver->banned)<span class="badge badge-inline badge-danger">{{ translate('Blocked') }}</span>@endif</td>
                                    <td>{{ $driver->phone }}</td>
                                    <td>{{ single_price($driver->total_collection) }}</td>
                                    <td>{{ single_price($driver->total_earning) }}</td>
                                    <td class="text-right"><a class="btn btn-soft-primary btn-sm" href="{{ route('delivery-staff.show', $driver->id) }}">{{ translate('Open') }}</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted">{{ translate('No delivery people yet') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h5 class="mb-0 h6">{{ translate('Settings') }}</h5></div>
                <div class="card-body">
                    <form action="{{ route('delivery-staff.settings') }}" method="POST">
                        @csrf
                        <div class="form-group">
                            <label class="aiz-checkbox">
                                <input type="checkbox" name="enabled" value="1" @checked(delivery_staff_enabled())>
                                <span class="aiz-square-check"></span>
                                <span>{{ translate('Use delivery staff') }}</span>
                            </label>
                        </div>
                        <div class="form-group">
                            <label for="fee">{{ translate('Pay per delivered order') }}</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="fee" name="fee" value="{{ get_setting('delivery_staff_fee', 0) }}" required>
                        </div>
                        <button type="submit" class="btn btn-primary">{{ translate('Save') }}</button>
                    </form>
                </div>
            </div>

            @can('add_delivery_boy')
                <div class="card">
                    <div class="card-header"><h5 class="mb-0 h6">{{ translate('Add a delivery person') }}</h5></div>
                    <div class="card-body">
                        <form action="{{ route('delivery-staff.store') }}" method="POST" autocomplete="off">
                            @csrf
                            @foreach (['name' => ['text', 'Name'], 'phone' => ['tel', 'Phone'], 'email' => ['email', 'Email (used to sign in)'], 'password' => ['password', 'Password']] as $field => [$type, $label])
                                <div class="form-group">
                                    <label for="{{ $field }}">{{ translate($label) }}</label>
                                    <input type="{{ $type }}" class="form-control" id="{{ $field }}" name="{{ $field }}"
                                        value="{{ $type === 'password' ? '' : old($field) }}" autocomplete="new-password" required>
                                </div>
                            @endforeach
                            <button type="submit" class="btn btn-primary">{{ translate('Add') }}</button>
                        </form>
                    </div>
                </div>
            @endcan
        </div>
    </div>
@endsection
