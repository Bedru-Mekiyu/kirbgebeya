<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The pages a delivery driver uses. Every query is limited to the driver's own orders. */
class DeliveryPanelController extends Controller
{
    private const DRIVER_STATUSES = ['picked_up', 'on_the_way', 'delivered'];

    public function index()
    {
        $open = $this->mine()->whereNotIn('delivery_status', Order::FINAL_DELIVERY_STATUSES)->latest('id')->get();
        $done = $this->mine()->where('delivery_status', 'delivered')->latest('delivery_history_date')->limit(30)->get();
        $balance = DB::table('delivery_boys')->where('user_id', Auth::id())->first();

        return view('delivery_panel.index', compact('open', 'done', 'balance'));
    }

    public function show($id)
    {
        $order = $this->mine()->with('orderDetails.product')->findOrFail($id);
        $next = in_array($order->delivery_status, Order::FINAL_DELIVERY_STATUSES) ? [] : array_values(array_filter(
            self::DRIVER_STATUSES,
            fn ($status) => $this->rank($status) > $this->rank($order->delivery_status)
        ));
        $shop = optional(\App\Models\User::find($order->seller_id))->shop;

        return view('delivery_panel.show', compact('order', 'next', 'shop'));
    }

    public function status(Request $request, $id)
    {
        $status = $request->validate(['status' => ['required', Rule::in(self::DRIVER_STATUSES)]])['status'];

        DB::transaction(function () use ($request, $id, $status) {
            $order = $this->mine()->lockForUpdate()->findOrFail($id);
            abort_if(
                in_array($order->delivery_status, Order::FINAL_DELIVERY_STATUSES) || $this->rank($status) <= $this->rank($order->delivery_status),
                422,
                translate('This order cannot move to that status')
            );

            // the same path the admin uses, so stock, notices and affiliate figures behave alike
            app(OrderController::class)->update_delivery_status($request->merge(['order_id' => $order->id, 'status' => $status]));

            $order = Order::findOrFail($order->id);
            $order->delivery_history_date = now();
            if ($status === 'delivered') {
                $this->recordDelivery($order);
            }
            $order->save();
        });
        flash(translate('Order updated'))->success();

        return redirect()->route('delivery.show', $id);
    }

    public function cancelRequest($id)
    {
        $order = $this->mine()->whereNotIn('delivery_status', Order::FINAL_DELIVERY_STATUSES)->findOrFail($id);
        $order->forceFill(['cancel_request' => 1, 'cancel_request_at' => now()])->save();
        flash(translate('The store has been asked to take this order back'))->success();

        return redirect()->route('delivery.show', $id);
    }

    /** Runs once per order, inside the locked status change: cash taken at the door and the driver's fee. */
    private function recordDelivery(Order $order): void
    {
        $cash = 0;
        if ($order->payment_type === 'cash_on_delivery' && $order->payment_status !== 'paid') {
            $cash = (float) $order->grand_total;
            $order->payment_status = 'paid';
            $order->orderDetails()->update(['payment_status' => 'paid']);
            $order->save();
            if ($order->commission_calculated == 0) {
                calculateCommissionAffilationClubPoint($order);
            }
        }

        $fee = max(0, (float) get_setting('delivery_staff_fee', 0));
        DB::table('delivery_boys')->where('user_id', Auth::id())->incrementEach(
            ['total_collection' => $cash, 'total_earning' => $fee],
            ['updated_at' => now()]
        );
        DB::table('delivery_histories')->insert([
            'order_id' => $order->id, 'delivery_boy_id' => Auth::id(), 'delivery_status' => 'delivered',
            'payment_type' => $order->payment_type, 'earning' => $fee, 'collection' => $cash,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function mine()
    {
        return Order::where('assign_delivery_boy', Auth::id());
    }

    private function rank(string $status): int
    {
        return (int) array_search($status, Order::DELIVERY_STATUSES);
    }
}
