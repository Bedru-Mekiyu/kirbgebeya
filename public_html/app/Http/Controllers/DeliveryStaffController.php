<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceEmailManager;
use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Utility\SmsUtility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/** The admin side of the store's delivery staff. */
class DeliveryStaffController extends Controller
{
    public function index()
    {
        $drivers = DB::table('delivery_boys')->join('users', 'users.id', '=', 'delivery_boys.user_id')
            ->where('users.user_type', 'delivery_boy')
            ->orderByDesc('delivery_boys.id')
            ->get(['users.id', 'users.name', 'users.email', 'users.phone', 'users.banned', 'total_collection', 'total_earning']);
        $cancelRequests = Order::where('cancel_request', 1)->whereNotIn('delivery_status', Order::FINAL_DELIVERY_STATUSES)
            ->with('delivery_boy')->latest('cancel_request_at')->get();

        return view('backend.delivery_staff.index', compact('drivers', 'cancelRequests'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules() + ['password' => 'required|string|min:8']);

        DB::transaction(function () use ($data) {
            $user = new User();
            $user->forceFill([
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                'password' => Hash::make($data['password']), 'user_type' => 'delivery_boy', 'email_verified_at' => now(),
            ])->save();
            DB::table('delivery_boys')->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        flash(translate('Delivery person added'))->success();

        return redirect()->route('delivery-staff.index');
    }

    public function show($id)
    {
        [$driver, $balance] = $this->find($id);
        $deliveries = DB::table('delivery_histories')->join('orders', 'orders.id', '=', 'delivery_histories.order_id')
            ->where('delivery_boy_id', $driver->id)->orderByDesc('delivery_histories.id')->limit(50)
            ->get(['orders.id as order_id', 'orders.code', 'earning', 'collection', 'delivery_histories.created_at']);
        $collections = DB::table('delivery_boy_collections')->where('user_id', $driver->id)->orderByDesc('id')->limit(50)->get();
        $payments = DB::table('delivery_boy_payments')->where('user_id', $driver->id)->orderByDesc('id')->limit(50)->get();

        return view('backend.delivery_staff.show', compact('driver', 'balance', 'deliveries', 'collections', 'payments'));
    }

    public function update(Request $request, $id)
    {
        [$driver] = $this->find($id);
        $data = $request->validate($this->rules($driver->id) + ['password' => 'nullable|string|min:8']);

        $driver->forceFill(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone']]);
        if (!empty($data['password'])) {
            $driver->password = Hash::make($data['password']);
        }
        $driver->save();
        flash(translate('Delivery person updated'))->success();

        return back();
    }

    public function ban($id)
    {
        [$driver] = $this->find($id);
        $driver->forceFill(['banned' => $driver->banned ? 0 : 1])->save();
        flash(translate($driver->banned ? 'Delivery person blocked' : 'Delivery person unblocked'))->success();

        return back();
    }

    public function assign(Request $request)
    {
        abort_unless(delivery_staff_enabled(), 404);
        $order = Order::findOrFail($request->order_id);
        abort_if(in_array($order->delivery_status, Order::FINAL_DELIVERY_STATUSES), 422, translate('This order is already finished'));

        $driver = null;
        if ($request->filled('delivery_boy')) {
            // otherwise the seller collects the cash, and commission would be worked out on that basis
            abort_unless(
                get_setting('product_manage_by_admin') == 1 || optional(User::find($order->seller_id))->user_type === 'admin',
                422,
                translate('This seller delivers their own orders')
            );
            $driver = User::where('user_type', 'delivery_boy')->where('banned', 0)->find($request->delivery_boy);
            abort_unless($driver, 422, translate('Choose an active delivery person'));
        }

        $changed = (int) $order->assign_delivery_boy !== (int) optional($driver)->id;
        $order->forceFill(['assign_delivery_boy' => optional($driver)->id, 'cancel_request' => 0, 'cancel_request_at' => null])->save();
        if ($driver && $changed) {
            $this->notify($driver, $order);
        }

        return 1;
    }

    public function collect(Request $request, $id)
    {
        return $this->settle($request, $id, 'total_collection', 'delivery_boy_collections', 'collection_amount', translate('Cash received'));
    }

    public function pay(Request $request, $id)
    {
        return $this->settle($request, $id, 'total_earning', 'delivery_boy_payments', 'payment', translate('Payment recorded'));
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['fee' => 'required|numeric|min:0|max:1000000']);

        foreach (['delivery_staff_enabled' => (int) $request->boolean('enabled'), 'delivery_staff_fee' => $data['fee']] as $type => $value) {
            $setting = BusinessSetting::where('type', $type)->first() ?? new BusinessSetting();
            $setting->type = $type;
            $setting->value = $value;
            $setting->save();
        }
        Cache::forget('business_settings');
        Cache::forget('business_settings_map');
        app()->forgetInstance('kirb_settings_map');
        flash(translate('Settings updated successfully'))->success();

        return back();
    }

    /** Takes an amount off a driver's balance and records it, never below zero. */
    private function settle(Request $request, $id, string $balance, string $table, string $column, string $message)
    {
        [$driver] = $this->find($id);
        $amount = round((float) $request->validate(['amount' => 'required|numeric|min:0.01'])['amount'], 2);

        $done = DB::transaction(function () use ($driver, $amount, $balance, $table, $column) {
            $row = DB::table('delivery_boys')->where('user_id', $driver->id)->lockForUpdate()->first();
            if ($amount > round((float) $row->$balance, 2)) {
                return false;
            }
            DB::table('delivery_boys')->where('id', $row->id)->update([$balance => round($row->$balance - $amount, 2), 'updated_at' => now()]);
            DB::table($table)->insert(['user_id' => $driver->id, $column => $amount, 'created_at' => now(), 'updated_at' => now()]);

            return true;
        });

        if (!$done) {
            flash(translate('The amount is more than the balance'))->error();

            return back()->withErrors(['amount' => translate('The amount is more than the balance')]);
        }
        flash($message)->success();

        return back();
    }

    private function find($id): array
    {
        $driver = User::where('user_type', 'delivery_boy')->findOrFail($id);
        $balance = DB::table('delivery_boys')->where('user_id', $driver->id)->first();
        abort_unless($balance, 404);

        return [$driver, $balance];
    }

    private function rules($ignore = null): array
    {
        return [
            'name' => 'required|string|max:191',
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($ignore)],
            'phone' => ['required', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($ignore)],
        ];
    }

    /** Tells the driver about a new order by email and SMS, when the store has them set up. */
    private function notify(User $driver, Order $order): void
    {
        try {
            if (config('mail.username') != null) {
                Mail::to($driver->email)->queue(new InvoiceEmailManager([
                    'view' => 'emails.invoice',
                    'subject' => translate('You have a new delivery. Order code') . ' - ' . $order->code,
                    'from' => config('mail.from.address'),
                    'order' => $order,
                ]));
            }
            if (addon_is_activated('otp_system') && optional(SmsTemplate::where('identifier', 'assign_delivery_boy')->first())->status == 1) {
                SmsUtility::assign_delivery_boy($driver->phone, $order->code);
            }
        } catch (\Exception $e) {
            report($e);
        }
    }
}
