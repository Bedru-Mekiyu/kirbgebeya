<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Controller;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\Order;
use App\Models\SellerPackage;
use App\Services\CheckoutService;
use Illuminate\Support\Facades\DB;
use Session;
use Auth;

class WalletController extends Controller
{
    public function pay()
    {
        if (!Session::has('payment_type')) {
            return redirect()->route('home');
        }

        if (Session::get('payment_type') == 'cart_payment') {
            $userId = (int) Auth::id();
            $combinedOrderId = (int) Session::get('combined_order_id');
            $checkoutService = app(CheckoutService::class);

            $outcome = DB::transaction(function () use ($userId, $combinedOrderId, $checkoutService) {
                $combinedOrder = CombinedOrder::where('id', $combinedOrderId)->lockForUpdate()->firstOrFail();
                if ((int) $combinedOrder->user_id !== $userId) {
                    abort(403, 'Unauthorized action.');
                }

                $hasUnpaid = Order::where('combined_order_id', $combinedOrder->id)
                    ->where('payment_status', '!=', 'paid')
                    ->exists();
                if (!$hasUnpaid) {
                    return 'already_paid';
                }

                if (!$checkoutService->debitWalletAtomic($userId, (float) $combinedOrder->grand_total)) {
                    return 'insufficient';
                }

                return 'paid';
            }, 3);

            if ($outcome === 'insufficient') {
                flash(translate('Insufficient wallet balance'))->warning();
                return redirect()->route('cart');
            }
            if ($outcome === 'already_paid') {
                Session::put('combined_order_id', $combinedOrderId);
                return redirect()->route('order_confirmed');
            }

            return (new CheckoutController)->checkout_done($combinedOrderId, null);
        } elseif (Session::get('payment_type') == 'customer_package_payment') {
            $customer_package = CustomerPackage::findOrFail(Session::get('payment_data')['customer_package_id']);
            $amount = $customer_package->amount;
        } elseif (Session::get('payment_type') == 'seller_package_payment') {
            $seller_package = SellerPackage::findOrFail(Session::get('payment_data')['seller_package_id']);
            $amount = $seller_package->amount;
        }
    }
}
