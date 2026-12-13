<?php

namespace App\Http\Controllers;

use App\Models\CommissionHistory;
use App\Models\Order;
use App\Models\OrderDetail;
use Illuminate\Http\Request;
use App\Models\SellerWithdrawRequest;
use App\Models\Payment;
use App\Models\Shop;
use App\Models\User;
use Session;
use Illuminate\Support\Facades\Notification;
use App\Notifications\PayoutNotification;

class CommissionController extends Controller
{
    //redirect to payment controllers according to selected payment gateway for seller payment
    public function pay_to_seller(Request $request)
    {
        if (!is_numeric($request->amount) || (float) $request->amount <= 0) {
            flash(translate('Enter an amount greater than zero.'))->error();
            return back();
        }
        // a withdraw request is paid once: a double click or a resent form must not pay it again
        if ($request->payment_withdraw == 'withdraw_request') {
            $withdraw_request = SellerWithdrawRequest::find($request->withdraw_request_id);
            if ($withdraw_request == null || $withdraw_request->status == '1') {
                flash(translate('This withdraw request has already been paid.'))->warning();
                return redirect()->route('withdraw_requests_all');
            }
            if ($withdraw_request->user_id != optional(Shop::find($request->shop_id))->user_id) {
                flash(translate('This withdraw request belongs to another seller.'))->error();
                return back();
            }
        }

        // While the seller is owed money a method is required, or the payment is booked as the seller paying.
        if (!in_array($request->payment_option, ['cash', 'bank_payment']) && optional(Shop::find($request->shop_id))->admin_to_pay > 0) {
            flash(translate('Select Payment Method'))->error();
            return back();
        }

        // Cash and bank transfers pay the seller, so they cannot exceed what is owed.
        if (in_array($request->payment_option, ['cash', 'bank_payment'])
            && round((float) $request->amount, 2) > round((float) optional(Shop::find($request->shop_id))->admin_to_pay, 2)) {
            flash(translate('The amount is more than this seller is owed.'))->error();
            return back();
        }

        $data['shop_id'] = $request->shop_id;
        $data['amount'] = $request->amount;
        $data['payment_method'] = $request->payment_option;
        $data['payment_withdraw'] = $request->payment_withdraw;
        $data['withdraw_request_id'] = $request->withdraw_request_id;

        if ($request->txn_code != null) {
            $data['txn_code'] = $request->txn_code;
        }
        else {
            $data['txn_code'] = null;
        }

        $request->session()->put('payment_type', 'seller_payment');
        $request->session()->put('payment_data', $data);

        if ($request->payment_option == 'cash') {
            return $this->seller_payment_done($request->session()->get('payment_data'), null);
        }
        elseif ($request->payment_option == 'bank_payment') {
            return $this->seller_payment_done($request->session()->get('payment_data'), null);
        }
        else {
            $payment_data = $request->session()->get('payment_data');

            $shop = Shop::findOrFail($payment_data['shop_id']);
            Shop::where('id', $shop->id)->increment('admin_to_pay', (float) $payment_data['amount']);

            $payment = new Payment;
            $payment->seller_id = $shop->user_id;
            $payment->amount = $payment_data['amount'];
            $payment->payment_method = 'Seller paid to admin';
            $payment->txn_code = $payment_data['txn_code'];
            $payment->payment_details = null;
            $payment->save();

            flash(translate('Payment completed'))->success();
            return redirect()->route('sellers.index');
        }
    }

    //redirects to this method after successfull seller payment
    public function seller_payment_done($payment_data, $payment_details){
        $shop = Shop::findOrFail($payment_data['shop_id']);
        Shop::where('id', $shop->id)->decrement('admin_to_pay', (float) $payment_data['amount']);

        $payment = new Payment;
        $payment->seller_id = $shop->user_id;
        $payment->amount = $payment_data['amount'];
        $payment->payment_method = $payment_data['payment_method'];
        $payment->txn_code = $payment_data['txn_code'];
        $payment->payment_details = $payment_details;
        $payment->save();

        if ($payment_data['payment_withdraw'] == 'withdraw_request') {
            $seller_withdraw_request = SellerWithdrawRequest::findOrFail($payment_data['withdraw_request_id']);
            $seller_withdraw_request->status = '1';
            $seller_withdraw_request->viewed = '1';
            $seller_withdraw_request->save();
        }

        $admin = get_admin();
        $recipientIds = array_values(array_unique(array_filter([$shop->user_id, $admin ? $admin->id : null])));
        $users = empty($recipientIds) ? collect() : User::findMany($recipientIds);
        Notification::send($users, new PayoutNotification($shop->user, $payment_data['amount'], 'paid'));

        Session::forget('payment_data');
        Session::forget('payment_type');

        if ($payment_data['payment_withdraw'] == 'withdraw_request') {
            flash(translate('Payment completed'))->success();
            return redirect()->route('withdraw_requests_all');
        }
        else {
            flash(translate('Payment completed'))->success();
            return redirect()->route('sellers.index');
        }
    }

    /**
     * Compute seller earning, admin commission, and shop balance delta for a single order detail.
     */
    private function computeOrderDetailCommission(
        $orderDetail,
        bool $isCod,
        bool $vendorCommissionActive,
        bool $categoryWiseCommission,
        float $defaultVendorCommission,
        bool $manageByAdmin
    ): ?array {
        $product = $orderDetail->product;
        $owner = $product ? $product->user : null;
        if (!$product || !$owner) {
            return null;
        }

        $commission_percentage = 0;
        if ($vendorCommissionActive) {
            if ($categoryWiseCommission && $product->main_category) {
                $commission_percentage = $product->main_category->commision_rate;
            } elseif ($owner->user_type == 'seller') {
                $commission_percentage = $defaultVendorCommission;
            }
        }

        if ($owner->user_type != 'seller' || !$owner->shop) {
            return null;
        }

        $admin_commission = ($orderDetail->price * $commission_percentage) / 100;
        if ($manageByAdmin) {
            $seller_earning = ($orderDetail->tax + $orderDetail->price) - $admin_commission;
            $delta = $seller_earning;
        } elseif ($isCod) {
            $seller_earning = ($orderDetail->tax + $orderDetail->shipping_cost + $orderDetail->price) - $admin_commission;
            $delta = -$admin_commission;
        } else {
            $seller_earning = ($orderDetail->tax + $orderDetail->shipping_cost + $orderDetail->price) - $admin_commission;
            $delta = $seller_earning;
        }

        return [
            'shop_id' => $owner->shop->id,
            'delta' => (float) $delta,
            'admin_commission' => $admin_commission,
            'seller_earning' => $seller_earning,
        ];
    }

    //calculate seller commission after payment
    /**
     * Cash on delivery and counter sales: the seller has the money and owes the platform its commission.
     * The admin point of sale only sells in-house products, so a counter sale of a seller's goods is theirs.
     */
    private function sellerCollected($order): bool
    {
        return $order->payment_type == 'cash_on_delivery' || $order->order_from == 'pos';
    }

    /** Takes back exactly what calculateCommission put on the shops' balances. */
    public function reverseCommission($order): void
    {
        if ($order->commission_calculated != 1) {
            return;
        }
        $collected = $this->sellerCollected($order);
        $manageByAdmin = (int) get_setting('product_manage_by_admin') === 1;
        $deltas = [];

        foreach (CommissionHistory::where('order_id', $order->id)->get() as $row) {
            $delta = $collected && !$manageByAdmin ? -$row->admin_commission : $row->seller_earning;
            $deltas[$row->seller_id] = ($deltas[$row->seller_id] ?? 0) + $delta;
        }

        foreach ($deltas as $sellerId => $delta) {
            if (!$collected && (int) $order->seller_id === (int) $sellerId) {
                $delta -= (float) $order->coupon_discount;
            }
            Shop::where('user_id', $sellerId)->decrement('admin_to_pay', (float) $delta);
        }
    }

    public function calculateCommission($order)
    {
        $order->loadMissing(['orderDetails.product.main_category', 'orderDetails.product.user.shop', 'shop']);
        $isCod = $this->sellerCollected($order);
        $vendorCommissionActive = (bool) get_setting('vendor_commission_activation');
        $categoryWiseCommission = (bool) get_setting('category_wise_commission');
        $defaultVendorCommission = (float) get_setting('vendor_commission');
        $manageByAdmin = (int) get_setting('product_manage_by_admin') === 1;

        $shopDeltas = [];
        $historyRows = [];
        $now = now();

        foreach ($order->orderDetails as $orderDetail) {
            $orderDetail->payment_status = 'paid';
            $entry = $this->computeOrderDetailCommission(
                $orderDetail,
                $isCod,
                $vendorCommissionActive,
                $categoryWiseCommission,
                $defaultVendorCommission,
                $manageByAdmin
            );
            if ($entry === null) {
                continue;
            }

            $shopDeltas[$entry['shop_id']] = ($shopDeltas[$entry['shop_id']] ?? 0.0) + $entry['delta'];
            $historyRows[] = [
                'order_id' => $order->id,
                'order_detail_id' => $orderDetail->id,
                'seller_id' => $orderDetail->seller_id,
                'admin_commission' => $entry['admin_commission'],
                'seller_earning' => $entry['seller_earning'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($order->orderDetails->isNotEmpty()) {
            OrderDetail::where('order_id', $order->id)->update(['payment_status' => 'paid']);
        }

        if (!empty($historyRows)) {
            CommissionHistory::insert($historyRows);
        }

        if (!$isCod && $order->shop != null && (float) $order->coupon_discount != 0.0) {
            $shopDeltas[$order->shop->id] = ($shopDeltas[$order->shop->id] ?? 0.0) - (float) $order->coupon_discount;
        }

        ksort($shopDeltas, SORT_NUMERIC);
        foreach ($shopDeltas as $shopId => $delta) {
            if ($delta > 0) {
                Shop::where('id', $shopId)->increment('admin_to_pay', $delta);
            } elseif ($delta < 0) {
                Shop::where('id', $shopId)->decrement('admin_to_pay', abs($delta));
            }
        }
    }
}
