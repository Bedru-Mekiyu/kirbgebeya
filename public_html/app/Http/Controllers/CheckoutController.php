<?php

namespace App\Http\Controllers;

// added for chapa
use App\Http\Controllers\Payment\ChapaController;

use App\Mail\GuestAccountOpeningMailManager;
use Illuminate\Http\Request;
use App\Models\Category;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Address;
use App\Models\Carrier;
use App\Models\CombinedOrder;
use App\Models\Country;
use App\Models\Product;
use App\Models\User;
use App\Utility\NotificationUtility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Session;
use Auth;
use Hash;
use Mail;

class CheckoutController extends Controller
{

    public function __construct()
    {
        //
    }

    //check the selected payment gateway and redirect to that controller accordingly
    public function checkout(Request $request)
    {
        // if guest checkout, create user
        if(auth()->user() == null){
            $guest_user = $this->createUser();
            if($guest_user == 0){
                flash(translate('Please try again later.'))->warning();
                return redirect()->route('checkout.shipping_info');
            }
        }

        if ($request->payment_option == null) {
            flash(translate('There is no payment option is selected.'))->warning();
            return redirect()->route('checkout.shipping_info');
        }
        $user = auth()->user();

        // Minimum order amount check (only hydrate cart with products when enabled)
        if (get_setting('minimum_order_amount_check') == 1) {
            $carts = Cart::with(kirb_product_cart_relations('product.'))
                ->where('user_id', $user->id)
                ->get();
            $subtotal = 0;
            foreach ($carts as $cartItem) {
                $product = $cartItem->product;
                if ($product) {
                    $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                }
            }
            if ($subtotal < get_setting('minimum_order_amount')) {
                flash(translate('You order amount is less than the minimum order amount'))->warning();
                return redirect()->route('home');
            }
        }
        // Minimum order amount check end
        
        if ($request->payment_option === 'wallet') {
            if (get_setting('wallet_system') != 1) {
                flash(translate('Wallet payment is currently disabled.'))->warning();
                return redirect()->route('checkout.shipping_info');
            }
            $walletCarts = Cart::with(kirb_product_cart_relations('product.'))
                ->where('user_id', $user->id)
                ->get();
            $walletTotal = 0;
            foreach ($walletCarts as $cartItem) {
                $product = $cartItem->product;
                if ($product) {
                    $walletTotal += (cart_product_price($cartItem, $product, false, false) + cart_product_tax($cartItem, $product, false)) * $cartItem['quantity'];
                }
                $walletTotal += (float) $cartItem['shipping_cost'] - (float) $cartItem['discount'];
            }
            if ((float) $user->balance < max(0, $walletTotal)) {
                flash(translate('Insufficient wallet balance'))->warning();
                return redirect()->route('cart');
            }
        }

        $storeResponse = (new OrderController)->store($request);
        if ($storeResponse instanceof \Illuminate\Http\RedirectResponse) {
            return $storeResponse;
        }

        $request->session()->put('payment_type', 'cart_payment');
        
        $data['combined_order_id'] = $request->session()->get('combined_order_id');
        $request->session()->put('payment_data', $data);
        if ($request->session()->get('combined_order_id') != null) {
            // If block for Online payment, wallet and cash on delivery. Else block for Offline payment
            $decorator = __NAMESPACE__ . '\\Payment\\' . str_replace(' ', '', ucwords(str_replace('_', ' ', $request->payment_option))) . "Controller";
            if (class_exists($decorator)) {
                return (new $decorator)->pay($request);
            }
            else {
                $combined_order = CombinedOrder::findOrFail($request->session()->get('combined_order_id'));
                $manual_payment_data = array(
                    'name'   => $request->payment_option,
                    'amount' => $combined_order->grand_total,
                    'trx_id' => $request->trx_id,
                    'photo'  => $request->photo
                );
                foreach ($combined_order->orders as $order) {
                    $order->manual_payment = 1;
                    $order->manual_payment_data = json_encode($manual_payment_data);
                    $order->save();
                }
                Cart::where('user_id', $user->id)->delete();
                if (function_exists('forget_user_cart_cache')) {
                    forget_user_cart_cache($user->id);
                }
                flash(translate('Your order has been placed successfully. Please submit payment information from purchase history'))->success();
                return redirect()->route('order_confirmed');
            }
        }
    }

    public function createUser()
    {
        $success = 1;
        $guest_shipping_info = Session::get('guest_shipping_info');
        if (empty($guest_shipping_info['name']) || empty($guest_shipping_info['email'])) {
            return 0;
        }
        $password = Str::random(12);
        $isEmailVerificationEnabled = get_setting('email_verification');

        // User Create
        $user = new User();
        $user->name = $guest_shipping_info['name'];
        $user->email = $guest_shipping_info['email'];
        $user->phone = addon_is_activated('otp_system') ? $guest_shipping_info['phone'] : null;
        $user->password = Hash::make($password);
        $user->email_verified_at = $isEmailVerificationEnabled != 1 ? date('Y-m-d H:i:s') : null;
        $user->save();

        // Account Opening and verification(if activated) eamil send
        $array['email'] = $user->email;
        $array['password'] = $password;
        $array['subject'] = translate('Account Opening Email');
        $array['from'] = config('mail.from.address');

        try {
            Mail::to($user->email)->queue(new GuestAccountOpeningMailManager($array));
            if($isEmailVerificationEnabled == 1){
                $user->sendEmailVerificationNotification();
            }
        } catch (\Exception $e) {
            $success = 0;
            $user->delete();
        }
        
        if($success == 0){
            return $success;
        }

        // User Address Create
        $address = new Address;
        $address->user_id       = $user->id;
        $address->address       = $guest_shipping_info['address'];
        $address->country_id    = $guest_shipping_info['country_id'];
        $address->state_id      = $guest_shipping_info['state_id'];
        $address->city_id       = $guest_shipping_info['city_id'];
        $address->postal_code   = $guest_shipping_info['postal_code'];
        $address->phone         = $guest_shipping_info['phone'];
        $address->longitude     = $guest_shipping_info['longitude'];
        $address->latitude      = $guest_shipping_info['latitude'];
        $address->save();

        $tempUserId = session('temp_user_id');
        Cart::where('temp_user_id', $tempUserId)
                    ->update([
                        'user_id' => $user->id,
                        'temp_user_id' => null,
                        'address_id' => $address->id
            ]);
        if (function_exists('forget_user_cart_cache')) {
            forget_user_cart_cache($user->id, $tempUserId);
        }
        
        auth()->login($user);
        
        Session::forget('temp_user_id');
        Session::forget('guest_shipping_info');
        
        return $success;
    }

    //redirects to this method after a successfull checkout
    public function checkout_done($combined_order_id, $payment)
    {
        $combined_order = CombinedOrder::findOrFail($combined_order_id);

        DB::transaction(function () use ($combined_order, $payment) {
            $orders = Order::where('combined_order_id', $combined_order->id)
                ->lockForUpdate()
                ->get();

            foreach ($orders as $order) {
                if ($order->payment_status === 'paid') {
                    continue;
                }
                $order->payment_status = 'paid';
                $order->payment_details = $payment;
                $order->save();

                if ($order->delivery_status === 'cancelled') {
                    $order->returnPaymentAfterCancel();
                    continue;
                }

                calculateCommissionAffilationClubPoint($order);
            }
        }, 3);

        Cart::where('user_id', $combined_order->user_id)->delete();
        if (function_exists('forget_user_cart_cache')) {
            forget_user_cart_cache($combined_order->user_id);
        }

        Session::put('combined_order_id', $combined_order_id);
        return redirect()->route('order_confirmed');
    }

    public function get_shipping_info(Request $request)
    {
        if(get_setting('guest_checkout_activation') == 0 && auth()->user() == null){
            return redirect()->route('user.login');
        }

        $carts = get_user_cart();
        if ($carts && count($carts) > 0) {
            if (auth()->check()) {
                auth()->user()->loadMissing(['addresses.city', 'addresses.state', 'addresses.country']);
            }
            $categories = Category::where('level', 0)->get();
            return view('frontend.shipping_info', compact('categories', 'carts'));
        }
        flash(translate('Your cart is empty'))->success();
        return back();
    }

    public function store_shipping_info(Request $request)
    {   
        $auth_user = auth()->user();
        if($auth_user == null && get_setting('guest_checkout_activation') == 0){
            return redirect()->route('user.login');
        }

        if($auth_user != null){
            if($request->address_id == null){
                flash(translate("Please add shipping address"))->warning();
                return redirect()->route('checkout.shipping_info');
            }

            Address::where('id', $request->address_id)->where('user_id', $auth_user->id)->firstOrFail();
            Cart::where('user_id', $auth_user->id)->update(['address_id' => $request->address_id]);
            if (function_exists('forget_user_cart_cache')) {
                forget_user_cart_cache($auth_user->id);
            }
            $carts = Cart::with(array_merge(kirb_product_cart_relations('product.'), ['address']))
                ->where('user_id', $auth_user->id)
                ->get();
            foreach ($carts as $cartItem) {
                if ($cartItem->relationLoaded('product') && $cartItem->product) {
                    app()->instance('kirb_single_product_' . $cartItem->product->id, $cartItem->product);
                }
            }
        }
        else{
            if(get_setting('guest_checkout_activation') == 1){
                if($request->name == null || $request->email == null || $request->address == null || 
                    $request->country_id == null || $request->state_id == null || $request->city_id == null || 
                        $request->postal_code == null || $request->phone == null) {
                    flash(translate("Please add shipping address"))->warning();
                    return redirect()->route('checkout.shipping_info');
                }
                $shipping_info['name'] = $request->name;
                $shipping_info['email'] = $request->email;
                $shipping_info['address'] = $request->address;
                $shipping_info['country_id'] = $request->country_id;
                $shipping_info['state_id'] = $request->state_id;
                $shipping_info['city_id'] = $request->city_id;
                $shipping_info['postal_code'] = $request->postal_code;
                $shipping_info['phone'] = '+'.$request->country_code.$request->phone;
                $shipping_info['longitude'] = $request->longitude;
                $shipping_info['latitude'] = $request->latitude;
                $request->session()->put('guest_shipping_info', $shipping_info);
            }
            $temp_user_id = $request->session()->get('temp_user_id');
            $carts = ($temp_user_id != null)
                ? Cart::with(kirb_product_cart_relations('product.'))->where('temp_user_id', $temp_user_id)->get()
                : collect();
            foreach ($carts as $cartItem) {
                if ($cartItem->relationLoaded('product') && $cartItem->product) {
                    app()->instance('kirb_single_product_' . $cartItem->product->id, $cartItem->product);
                }
            }
        }

        if ($carts->isEmpty()) {
            flash(translate('Your cart is empty'))->warning();
            return redirect()->route('home');
        }

        $carrier_list = array();
        if (get_setting('shipping_type') == 'carrier_wise_shipping') {
            $country_id = $auth_user != null ? optional($carts[0]['address'])->country_id : $request->country_id;
            $zone = optional(Country::where('id', $country_id)->first())->zone_id;

            $carrier_query = Carrier::where('status', 1);
            $carrier_query->whereIn('id',function ($query) use ($zone) {
                $query->select('carrier_id')->from('carrier_range_prices')
                    ->where('zone_id', $zone);
            })->orWhere('free_shipping', 1);
            $carrier_list = $carrier_query->get();
        }

        return view('frontend.delivery_info', compact('carts', 'carrier_list'));
    }

    public function store_delivery_info(Request $request)
    {   
        $authUser = auth()->user();
        $tempUser = $request->session()->has('temp_user_id') ? $request->session()->get('temp_user_id') : null;
        $cartRelations = kirb_product_cart_relations('product.');
        $carts = $authUser != null ?
                Cart::with($cartRelations)->where('user_id', $authUser->id)->get() :
                ($tempUser != null ? Cart::with($cartRelations)->where('temp_user_id', $tempUser)->get() : collect());

        if (!$carts || $carts->isEmpty()) {
            flash(translate('Your cart is empty'))->warning();
            return redirect()->route('home');
        }

        $shipping_info = $authUser != null ? Address::with(['country', 'state', 'city'])->where('id', $carts[0]['address_id'])->first() : null;
        $deliveryInfo = [];

        // Logged In User Delivery info
        if($authUser != null && $shipping_info != null){
            $deliveryInfo['country_id'] = $shipping_info->country_id;
            $deliveryInfo['city_id'] = $shipping_info->city_id;
        }
        
        // Guest User Shipping info 
        elseif($tempUser != null){
            $guestShipping = Session::get('guest_shipping_info', []);
            $deliveryInfo['country_id'] = $guestShipping['country_id'] ?? null;
            $deliveryInfo['city_id'] = $guestShipping['city_id'] ?? null;
        }

        $total = 0;
        $tax = 0;
        $shipping = 0;
        $subtotal = 0;
        $shippingTypeSetting = get_setting('shipping_type');

        if ($carts && count($carts) > 0) {
            foreach ($carts as $key => $cartItem) {
                $product = $cartItem->product;
                if (!$product) {
                    continue;
                }
                $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];

                if ($shippingTypeSetting != 'carrier_wise_shipping' || $request['shipping_type_' . $product->user_id] == 'pickup_point') {
                    if ($request['shipping_type_' . $product->user_id] == 'pickup_point') {
                        $cartItem['shipping_type'] = 'pickup_point';
                        $cartItem['pickup_point'] = $request['pickup_point_id_' . $product->user_id];
                    } else {
                        $cartItem['shipping_type'] = 'home_delivery';
                    }
                    $cartItem['shipping_cost'] = 0;
                    if ($cartItem['shipping_type'] == 'home_delivery') {
                        $cartItem['shipping_cost'] = getShippingCost($carts, $key, $deliveryInfo);
                    }
                } else {
                    $cartItem['shipping_type'] = 'carrier';
                    $cartItem['carrier_id'] = $request['carrier_id_' . $product->user_id];
                    $cartItem['shipping_cost'] = getShippingCost($carts, $key, $deliveryInfo, $cartItem['carrier_id']);
                }

                $shipping += $cartItem['shipping_cost'];
                $cartItem->save();
            }
            $total = $subtotal + $tax + $shipping;

            return view('frontend.payment_select', compact('carts', 'shipping_info', 'total'));
        } else {
            flash(translate('Your Cart was empty'))->warning();
            return redirect()->route('home');
        }
    }

    public function apply_coupon_code(Request $request)
    {   
        $user       = auth()->user();
        $temp_user  = Session::has('temp_user_id') ? Session::get('temp_user_id') : null;
        $coupon     = Coupon::where('code', $request->code)->first();
        $response_message = array();

        // if the Coupon type is Welcome base, check the user has this coupon or not
        $canUseCoupon = true;
        if($coupon && $coupon->type == 'welcome_base'){
            if($user != null) {
                // $userCoupon = user assigned coupon
                $userCoupon = $user->userCoupon;
                if(!$userCoupon){
                    $canUseCoupon = false;
                }
            }
            else {
                $canUseCoupon = false; 
            }
        }
        
        if ($coupon != null && $canUseCoupon) {

            //  Coupon expiry Check
            if($coupon->type != 'welcome_base') {
                $validationDateCheckCondition  = strtotime(date('d-m-Y')) >= $coupon->start_date && strtotime(date('d-m-Y')) <= $coupon->end_date;
            }
            else {
                $validationDateCheckCondition = false;
                if($userCoupon){
                    $validationDateCheckCondition  = $userCoupon->expiry_date >= strtotime(date('d-m-Y H:i:s')) ;
                }
            }
            if ($validationDateCheckCondition) {
                if (($user == null && Session::has('temp_user_id')) || CouponUsage::where('user_id', $user->id)->where('coupon_id', $coupon->id)->first() == null) {
                    $coupon_details = json_decode($coupon->details);

                    $cartRelations = kirb_product_cart_relations('product.');
                    $carts = $user != null ?
                            Cart::with($cartRelations)->where('user_id', $user->id)->where('owner_id', $coupon->user_id)->get() :
                            Cart::with($cartRelations)->where('owner_id', $coupon->user_id)->where('temp_user_id', $temp_user)->get();

                    $coupon_discount = 0;

                    if ($coupon->type == 'cart_base' || $coupon->type == 'welcome_base') {
                        $subtotal = 0;
                        $tax = 0;
                        $shipping = 0;
                        foreach ($carts as $key => $cartItem) {
                            $product = $cartItem->product;
                            if (!$product) {
                                continue;
                            }
                            $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                            $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                            $shipping += $cartItem['shipping_cost'];
                        }
                        $sum = $subtotal + $tax + $shipping;
                        if ($coupon->type == 'cart_base' && $sum >= $coupon_details->min_buy) {
                            if ($coupon->discount_type == 'percent') {
                                $coupon_discount = ($sum * $coupon->discount) / 100;
                                $coupon_discount = min($coupon_discount, (float) $coupon_details->max_discount, $sum);
                            } elseif ($coupon->discount_type == 'amount') {
                                $coupon_discount = min((float) $coupon->discount, $sum);
                            }
                        }
                        elseif ($coupon->type == 'welcome_base' && $sum >= $userCoupon->min_buy)  {
                            $coupon_discount  = $userCoupon->discount_type == 'percent' ?  (($sum * $userCoupon->discount) / 100) : $userCoupon->discount;
                            $coupon_discount  = min((float) $coupon_discount, $sum);
                        }
                    }
                    elseif ($coupon->type == 'product_base') {
                        foreach ($carts as $key => $cartItem) {
                            $product = $cartItem->product;
                            if (!$product) {
                                continue;
                            }
                            foreach ($coupon_details as $key => $coupon_detail) {
                                if ($coupon_detail->product_id == $cartItem['product_id']) {
                                    if ($coupon->discount_type == 'percent') {
                                        $coupon_discount += (cart_product_price($cartItem, $product, false, false) * $coupon->discount / 100) * $cartItem['quantity'];
                                    } elseif ($coupon->discount_type == 'amount') {
                                        $itemTotal = cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                                        $coupon_discount += min((float) $coupon->discount * $cartItem['quantity'], $itemTotal);
                                    }
                                }
                            }
                        }
                    }

                    if ($coupon_discount > 0 && count($carts) > 0) {

                        $cart = $user != null ?
                                    Cart::where('user_id', $user->id)->where('owner_id', $coupon->user_id):
                                    Cart::where('temp_user_id', $temp_user)->where('owner_id', $coupon->user_id);

                        $cart->update(
                            [
                                'discount' => $coupon_discount / count($carts),
                                'coupon_code' => $request->code,
                                'coupon_applied' => 1
                            ]
                        );
                        if (function_exists('forget_user_cart_cache')) {
                            forget_user_cart_cache($user ? $user->id : null, $temp_user);
                        }

                        $response_message['response'] = 'success';
                        $response_message['message'] = translate('Coupon has been applied');
                    } else {
                        $response_message['response'] = 'warning';
                        $response_message['message'] = translate('This coupon is not applicable to your cart products!');
                    }
                } else {
                    $response_message['response'] = 'warning';
                    $response_message['message'] = translate('You already used this coupon!');
                }
            } else {
                $response_message['response'] = 'warning';
                $response_message['message'] = translate('Coupon expired!');
            }
        } else {
            $response_message['response'] = 'danger';
            $response_message['message'] = translate('Invalid coupon!');
        }

        $carts = get_user_cart();
        // $shipping_info = Address::where('id', $carts[0]['address_id'])->first();
        
        $returnHTML = view('frontend.'.get_setting('homepage_select').'.partials.cart_summary', compact('coupon', 'carts'))->render();
        return response()->json(array('response_message' => $response_message, 'html'=>$returnHTML));
    }

    public function remove_coupon_code(Request $request)
    {
        $user       = auth()->user();
        $temp_user  = Session::has('temp_user_id') ? Session::get('temp_user_id') : null;
        $cartsQuery = $user != null ? Cart::where('user_id', $user->id) : Cart::where('temp_user_id', $temp_user);
        $cartsQuery->update(
            [
                'discount' => 0.00,
                'coupon_code' => '',
                'coupon_applied' => 0
            ]
        );
        if (function_exists('forget_user_cart_cache')) {
            forget_user_cart_cache($user ? $user->id : null, $temp_user);
        }

        $coupon = Coupon::where('code', $request->code)->first();
        $carts = get_user_cart();

        // $shipping_info = Address::where('id', $carts[0]['address_id'])->first();

        return view('frontend.'.get_setting('homepage_select').'.partials.cart_summary', compact('coupon', 'carts'));
    }

    public function order_confirmed()
    {
        $combined_order = CombinedOrder::with(['orders.user', 'orders.orderDetails.product.user'])
            ->findOrFail(Session::get('combined_order_id'));

        Cart::where('user_id', $combined_order->user_id)
            ->delete();
        if (function_exists('forget_user_cart_cache')) {
            forget_user_cart_cache($combined_order->user_id);
        }

        Session::forget('club_point');
        Session::forget('combined_order_id');

        foreach($combined_order->orders as $order){
            if($order->notified == 0){
                NotificationUtility::sendOrderPlacedNotification($order);
                $order->notified = 1;
                $order->save();
            }
        }

        return view('frontend.order_confirmed', compact('combined_order'));
    }

    public function guestCustomerInfoCheck(Request $request){
        $user = addon_is_activated('otp_system') ? 
                User::where('email', $request->email)->orWhere('phone','+'.$request->phone)->first() :
                User::where('email', $request->email)->first();
        return ($user != null) ? true : false;
    }
}
