<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\Address;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Cart;
use App\Models\Product;
use App\Models\OrderDetail;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\BusinessSetting;
use App\Models\User;
use DB;
use \App\Utility\NotificationUtility;
use App\Models\CombinedOrder;
use App\Http\Controllers\AffiliateController;
use App\Services\CheckoutService;

class OrderController extends Controller
{
    public function store(Request $request, $set_paid = false)
    {
        $authUserId = (int) auth()->user()->id;
        $cartItems = Cart::where('user_id', $authUserId)->get();

        if ($cartItems->isEmpty()) {
            return response()->json([
                'combined_order_id' => 0,
                'result' => false,
                'message' => translate('Cart is Empty')
            ]);
        }

        if (get_setting('minimum_order_amount_check') == 1) {
            $subtotal = 0;
            foreach ($cartItems as $cartItem) {
                $product = Product::find($cartItem['product_id']);
                if ($product) {
                    $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                }
            }
            if ($subtotal < get_setting('minimum_order_amount')) {
                return $this->failed(translate("You order amount is less then the minimum order amount"));
            }
        }

        $checkoutService = app(CheckoutService::class);

        try {
            $txResult = DB::transaction(function () use ($request, $set_paid, $authUserId, $checkoutService) {
                $cartItems = Cart::where('user_id', $authUserId)->lockForUpdate()->get();
                if ($cartItems->isEmpty()) {
                    throw new \DomainException('CART_EMPTY');
                }

                $user = User::findOrFail($authUserId);
                $address = Address::where('id', $cartItems->first()->address_id)->first();
                $shippingAddress = [];
                if ($address != null) {
                    $shippingAddress['name']        = $user->name;
                    $shippingAddress['email']       = $user->email;
                    $shippingAddress['address']     = $address->address;
                    $shippingAddress['country']     = $address->country ? $address->country->name : ($address->country_id ?? '');
                    $shippingAddress['state']       = $address->state ? $address->state->name : ($address->state_id ?? '');
                    $shippingAddress['city']        = $address->city ? $address->city->name : ($address->city_id ?? '');
                    $shippingAddress['postal_code'] = $address->postal_code;
                    $shippingAddress['phone']       = $address->phone;
                    if ($address->latitude || $address->longitude) {
                        $shippingAddress['lat_lang'] = $address->latitude . ',' . $address->longitude;
                    }
                }

                $combined_order = new CombinedOrder;
                $combined_order->user_id = $user->id;
                $combined_order->shipping_address = json_encode($shippingAddress);
                $combined_order->save();

                $seller_products = [];
                foreach ($cartItems as $cartItem) {
                    $product = Product::find($cartItem['product_id']);
                    if (!$product) {
                        throw new \DomainException('INSUFFICIENT_STOCK:');
                    }
                    $seller_products[$product->user_id][] = $cartItem;
                }

                $lastOrder = null;
                foreach ($seller_products as $seller_product) {
                    usort($seller_product, fn ($a, $b) => (int) $a['product_id'] <=> (int) $b['product_id']);

                    $order = new Order;
                    $order->combined_order_id = $combined_order->id;
                    $order->user_id = $user->id;
                    $order->shipping_address = $combined_order->shipping_address;
                    $order->order_from = 'app';
                    $order->payment_type = $request->payment_type;
                    $order->delivery_viewed = '0';
                    $order->payment_status_viewed = '0';
                    $order->code = $checkoutService->generateOrderCode();
                    $order->date = strtotime('now');
                    $order->payment_status = $set_paid ? 'paid' : 'unpaid';
                    $order->save();

                    $subtotal = 0;
                    $tax = 0;
                    $shipping = 0;
                    $coupon_discount = 0;

                    foreach ($seller_product as $cartItem) {
                        $product = Product::find($cartItem['product_id']);
                        $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                        $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                        $coupon_discount += $cartItem['discount'];
                        $product_variation = $cartItem['variation'];

                        if ($product->digital != 1) {
                            if (!$checkoutService->decrementStockAtomic($product, $product_variation, (int) $cartItem['quantity'])) {
                                throw new \DomainException('INSUFFICIENT_STOCK:' . $product->name);
                            }
                        } else {
                            Product::where('id', $product->id)->increment('num_of_sale', (int) $cartItem['quantity']);
                        }

                        $order_detail = new OrderDetail;
                        $order_detail->order_id = $order->id;
                        $order_detail->seller_id = $product->user_id;
                        $order_detail->product_id = $product->id;
                        $order_detail->variation = $product_variation;
                        $order_detail->price = cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                        $order_detail->tax = cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                        $order_detail->shipping_type = $cartItem['shipping_type'];
                        $order_detail->product_referral_code = $cartItem['product_referral_code'];
                        $order_detail->shipping_cost = $cartItem['shipping_cost'];

                        $shipping += $order_detail->shipping_cost;

                        if (addon_is_activated('club_point')) {
                            $order_detail->earn_point = $product->earn_point;
                        }

                        $order_detail->quantity = $cartItem['quantity'];
                        $order_detail->save();

                        $order->seller_id = $product->user_id;
                        $order->shipping_type = $cartItem['shipping_type'];
                        if ($cartItem['shipping_type'] == 'pickup_point') {
                            $order->pickup_point_id = $cartItem['pickup_point'];
                        }
                        if ($cartItem['shipping_type'] == 'carrier') {
                            $order->carrier_id = $cartItem['carrier_id'];
                        }

                        if ($product->added_by == 'seller' && $product->user && $product->user->seller != null) {
                            $seller = $product->user->seller;
                            $seller->num_of_sale += $cartItem['quantity'];
                            $seller->save();
                        }

                        if (addon_is_activated('affiliate_system') && $order_detail->product_referral_code) {
                            $referred_by_user = User::where('referral_code', $order_detail->product_referral_code)->first();
                            if ($referred_by_user) {
                                $affiliateController = new AffiliateController;
                                $affiliateController->processAffiliateStats($referred_by_user->id, 0, $order_detail->quantity, 0, 0);
                            }
                        }
                    }

                    $order->grand_total = $subtotal + $tax + $shipping;

                    if ($seller_product[0]->coupon_code != null) {
                        $order->coupon_discount = $coupon_discount;
                        $order->grand_total -= $coupon_discount;

                        $coupon = Coupon::where('code', $seller_product[0]->coupon_code)->first();
                        if ($coupon) {
                            $coupon_usage = new CouponUsage;
                            $coupon_usage->user_id = $user->id;
                            $coupon_usage->coupon_id = $coupon->id;
                            $coupon_usage->save();
                        }
                    }

                    $combined_order->grand_total += $order->grand_total;

                    if (strpos((string) $request->payment_type, "manual_payment_") !== false) {
                        $order->manual_payment = 1;
                    }

                    $order->save();
                    $lastOrder = $order;
                }

                $combined_order->save();
                Cart::where('user_id', $authUserId)->delete();

                return ['combined_order_id' => $combined_order->id, 'order' => $lastOrder];
            }, 3);
        } catch (\DomainException $e) {
            if ($e->getMessage() === 'CART_EMPTY') {
                return response()->json([
                    'combined_order_id' => 0,
                    'result' => false,
                    'message' => translate('Cart is Empty')
                ]);
            }
            if (strpos($e->getMessage(), 'INSUFFICIENT_STOCK:') === 0) {
                $productName = substr($e->getMessage(), strlen('INSUFFICIENT_STOCK:'));
                return response()->json([
                    'combined_order_id' => 0,
                    'result' => false,
                    'message' => translate('The requested quantity is not available for ') . $productName
                ]);
            }
            throw $e;
        }

        if (
            $txResult['order'] && (
                $request->payment_type == 'cash_on_delivery'
                || $request->payment_type == 'wallet'
                || strpos((string) $request->payment_type, "manual_payment_") !== false
            )
        ) {
            NotificationUtility::sendOrderPlacedNotification($txResult['order']);
        }

        return response()->json([
            'combined_order_id' => $txResult['combined_order_id'],
            'result' => true,
            'message' => translate('Your order has been placed successfully')
        ]);
    }

    public function order_cancel($id)
    {
        $order = Order::where('id', $id)->where('user_id', auth()->user()->id)->first();
        if ($order && ($order->delivery_status == 'pending' && $order->payment_status == 'unpaid')) {
            $order->delivery_status = 'cancelled';
            $order->save();

            foreach ($order->orderDetails as $key => $orderDetail) {
                $orderDetail->delivery_status = 'cancelled';
                $orderDetail->save();
                product_restock($orderDetail);
            }

            return $this->success(translate('Order has been canceled successfully'));
        } else {
            return  $this->failed(translate('Something went wrong'));
        }
    }
}
