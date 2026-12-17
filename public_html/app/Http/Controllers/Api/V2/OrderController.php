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
use App\Models\Seller;
use App\Services\CheckoutService;

class OrderController extends Controller
{
    public function store(Request $request, $set_paid = false)
    {
        $authUserId = (int) auth()->user()->id;

        // Only WalletController takes the money, and it passes $set_paid.
        if ($request->payment_type == 'wallet' && !$set_paid) {
            return $this->failed(translate('Please pay with your wallet from the payment page.'));
        }

        if (get_setting('minimum_order_amount_check') == 1) {
            $cartItems = Cart::with(kirb_product_cart_relations('product.'))
                ->where('user_id', $authUserId)
                ->get();

            if ($cartItems->isEmpty()) {
                return response()->json([
                    'combined_order_id' => 0,
                    'result' => false,
                    'message' => translate('Cart is Empty')
                ]);
            }

            $subtotal = 0;
            foreach ($cartItems as $cartItem) {
                $product = $cartItem->product;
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
                $cartItems = Cart::with(array_merge(kirb_product_cart_relations('product.'), ['product.user.seller']))
                    ->where('user_id', $authUserId)
                    ->lockForUpdate()
                    ->get();
                if ($cartItems->isEmpty()) {
                    throw new \DomainException('CART_EMPTY');
                }

                // the discount is what the cart earns now, however it was last edited
                \App\Utility\CouponUtility::revalidate($cartItems);

                $seller_products = [];
                $physicalItems = [];
                $digitalItems = [];
                foreach ($cartItems as $cartItem) {
                    $product = $cartItem->product;
                    if (!$product || !$checkoutService->canBeOrdered($cartItem)) {
                        throw new \DomainException('INSUFFICIENT_STOCK:');
                    }
                    $seller_products[$product->user_id][] = $cartItem;
                    if ((int) $product->digital !== 1) {
                        $physicalItems[] = $cartItem;
                    } else {
                        $digitalItems[] = $cartItem;
                    }
                }

                usort($physicalItems, function ($a, $b) {
                    $cmp = (int) $a['product_id'] <=> (int) $b['product_id'];
                    return $cmp !== 0 ? $cmp : strcmp((string) $a['variation'], (string) $b['variation']);
                });
                foreach ($physicalItems as $cartItem) {
                    $product = $cartItem->product;
                    if (!$checkoutService->decrementStockAtomic($product, $cartItem['variation'], (int) $cartItem['quantity'])) {
                        throw new \DomainException('INSUFFICIENT_STOCK:' . $product->name);
                    }
                }

                usort($digitalItems, fn ($a, $b) => (int) $a['product_id'] <=> (int) $b['product_id']);
                foreach ($digitalItems as $cartItem) {
                    $product = $cartItem->product;
                    Product::where('id', $product->id)->increment('num_of_sale', (int) $cartItem['quantity']);
                    app()->forgetInstance('kirb_single_product_' . $product->id);
                }

                $user = User::findOrFail($authUserId);
                $address = Address::with(['country', 'state', 'city'])->where('id', $cartItems->first()->address_id)->first();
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

                ksort($seller_products, SORT_NUMERIC);
                $couponsByCode = [];
                $referrersByCode = [];
                $affiliateActive = addon_is_activated('affiliate_system');
                $clubPointActive = addon_is_activated('club_point');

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
                        $product = $cartItem->product;
                        $qty = (int) $cartItem['quantity'];
                        $itemPrice = cart_product_price($cartItem, $product, false, false) * $qty;
                        $itemTax = cart_product_tax($cartItem, $product, false) * $qty;
                        $subtotal += $itemPrice;
                        $tax += $itemTax;
                        $coupon_discount += $cartItem['discount'];
                        $product_variation = $cartItem['variation'];

                        $order_detail = new OrderDetail;
                        $order_detail->order_id = $order->id;
                        $order_detail->seller_id = $product->user_id;
                        $order_detail->product_id = $product->id;
                        $order_detail->variation = $product_variation;
                        $order_detail->price = $itemPrice;
                        $order_detail->tax = $itemTax;
                        $order_detail->shipping_type = $cartItem['shipping_type'];
                        $order_detail->product_referral_code = $cartItem['product_referral_code'];
                        $order_detail->shipping_cost = $cartItem['shipping_cost'];

                        $shipping += $order_detail->shipping_cost;

                        if ($clubPointActive) {
                            $order_detail->earn_point = $product->earn_point;
                        }

                        $order_detail->quantity = $qty;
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
                            Seller::where('id', $product->user->seller->id)
                                ->increment('num_of_sale', $qty);
                        }

                        if ($affiliateActive && $order_detail->product_referral_code) {
                            $refCode = $order_detail->product_referral_code;
                            if (!array_key_exists($refCode, $referrersByCode)) {
                                $referrersByCode[$refCode] = User::where('referral_code', $refCode)->first();
                            }
                            $referred_by_user = $referrersByCode[$refCode];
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

                        $couponCode = $seller_product[0]->coupon_code;
                        if (!array_key_exists($couponCode, $couponsByCode)) {
                            $couponsByCode[$couponCode] = Coupon::where('code', $couponCode)->first();
                        }
                        $coupon = $couponsByCode[$couponCode];
                        if ($coupon) {
                            $coupon_usage = new CouponUsage;
                            $coupon_usage->user_id = $user->id;
                            $coupon_usage->coupon_id = $coupon->id;
                            $coupon_usage->save();
                        }
                    }

                    $order->grand_total = $checkoutService->payableTotal($order->grand_total);
                    $combined_order->grand_total += $order->grand_total;

                    if (strpos((string) $request->payment_type, "manual_payment_") !== false) {
                        $order->manual_payment = 1;
                    }

                    $order->save();
                    $lastOrder = $order;
                }

                $combined_order->save();
                Cart::where('user_id', $authUserId)->delete();
                if (function_exists('forget_user_cart_cache')) {
                    forget_user_cart_cache($authUserId);
                }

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
                product_restock($orderDetail);
                $orderDetail->delivery_status = 'cancelled';
                $orderDetail->save();
            }

            return $this->success(translate('Order has been canceled successfully'));
        } else {
            return  $this->failed(translate('Something went wrong'));
        }
    }
}
