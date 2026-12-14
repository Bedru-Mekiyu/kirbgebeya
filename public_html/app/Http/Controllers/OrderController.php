<?php

namespace App\Http\Controllers;

use App\Http\Controllers\AffiliateController;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Cart;
use App\Models\Address;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\OrderDetail;
use App\Models\CouponUsage;
use App\Models\Coupon;
use App\Models\User;
use App\Models\CombinedOrder;
use App\Models\SmsTemplate;
use Auth;
use Mail;
use App\Mail\InvoiceEmailManager;
use App\Models\OrdersExport;
use App\Utility\NotificationUtility;
use CoreComponentRepository;
use App\Utility\SmsUtility;
use App\Models\Seller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\CheckoutService;

class OrderController extends Controller
{

    public function __construct()
    {
        // Staff Permission Check
        $this->middleware(['permission:view_all_orders|view_inhouse_orders|view_seller_orders|view_pickup_point_orders'])->only('all_orders');
        $this->middleware(['permission:view_order_details'])->only('show');
        $this->middleware(['permission:delete_order'])->only('destroy','bulk_order_delete');
    }

    // All Orders
    public function all_orders(Request $request)
    {
        CoreComponentRepository::instantiateShopRepository();

        $date = $request->date;
        $sort_search = null;
        $delivery_status = null;
        $payment_status = '';

        $orders = Order::orderBy('id', 'desc');
        $admin_user_id = optional(get_admin())->id;


        if (
            Route::currentRouteName() == 'inhouse_orders.index' &&
            Auth::user()->can('view_inhouse_orders')
        ) {
            $orders = $orders->where('orders.seller_id', '=', $admin_user_id);
        } else if (
            Route::currentRouteName() == 'seller_orders.index' &&
            Auth::user()->can('view_seller_orders')
        ) {
            $orders = $orders->where('orders.seller_id', '!=', $admin_user_id);
        } else if (
            Route::currentRouteName() == 'pick_up_point.index' &&
            Auth::user()->can('view_pickup_point_orders')
        ) {
            if (get_setting('vendor_system_activation') != 1) {
                $orders = $orders->where('orders.seller_id', '=', $admin_user_id);
            }
            $orders->where('shipping_type', 'pickup_point')->orderBy('code', 'desc');
            if (
                Auth::user()->user_type == 'staff' &&
                Auth::user()->staff->pick_up_point != null
            ) {
                $orders->where('shipping_type', 'pickup_point')
                    ->where('pickup_point_id', Auth::user()->staff->pick_up_point->id);
            }
        } else if (
            Route::currentRouteName() == 'all_orders.index' &&
            Auth::user()->can('view_all_orders')
        ) {
            if (get_setting('vendor_system_activation') != 1) {
                $orders = $orders->where('orders.seller_id', '=', $admin_user_id);
            }
        } else {
            abort(403);
        }

        if ($request->search) {
            $sort_search = $request->search;
            $orders = $orders->where('code', 'like', '%' . $sort_search . '%');
        }
        if ($request->payment_status != null) {
            $orders = $orders->where('payment_status', $request->payment_status);
            $payment_status = $request->payment_status;
        }
        if ($request->delivery_status != null) {
            $orders = $orders->where('delivery_status', $request->delivery_status);
            $delivery_status = $request->delivery_status;
        }
        if ($date != null) {
            $orders = $orders->where('created_at', '>=', date('Y-m-d', strtotime(explode(" to ", $date)[0])) . '  00:00:00')
                ->where('created_at', '<=', date('Y-m-d', strtotime(explode(" to ", $date)[1])) . '  23:59:59');
        }
        $orders = $orders->paginate(15);
        return view('backend.sales.index', compact('orders', 'sort_search', 'payment_status', 'delivery_status', 'date'));
    }

    public function show($id)
    {
        $order = Order::findOrFail(decrypt($id));
        $order_shipping_address = json_decode($order->shipping_address);
        $city = $order_shipping_address->city ?? '';
        $delivery_boys = $city !== ''
            ? User::where('city', $city)->where('user_type', 'delivery_boy')->get()
            : collect();

        $order->viewed = 1;
        $order->save();
        return view('backend.sales.show', compact('order', 'delivery_boys'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $authUser = Auth::user();
        $checkoutService = app(CheckoutService::class);

        try {
            $combinedOrderId = DB::transaction(function () use ($request, $authUser, $checkoutService) {
                $carts = Cart::with(array_merge(kirb_product_cart_relations('product.'), ['product.user.seller']))
                    ->where('user_id', $authUser->id)
                    ->lockForUpdate()
                    ->get();
                if ($carts->isEmpty()) {
                    throw new \DomainException('CART_EMPTY');
                }

                $seller_products = [];
                $physicalItems = [];
                $digitalItems = [];
                foreach ($carts as $cartItem) {
                    $product = $cartItem->product;
                    if (!$product) {
                        throw new \DomainException('INSUFFICIENT_STOCK:');
                    }
                    $seller_products[$product->user_id][] = $cartItem;
                    if ((int) $product->digital !== 1) {
                        $physicalItems[] = $cartItem;
                    } else {
                        $digitalItems[] = $cartItem;
                    }
                }

                // Global deterministic lock order across all sellers prevents multi-seller stock deadlocks.
                usort($physicalItems, function ($a, $b) {
                    $cmp = (int) $a['product_id'] <=> (int) $b['product_id'];
                    return $cmp !== 0 ? $cmp : strcmp((string) $a['variation'], (string) $b['variation']);
                });
                foreach ($physicalItems as $cartItem) {
                    $product = $cartItem->product;
                    if (!$checkoutService->decrementStockAtomic($product, $cartItem['variation'], (int) $cartItem['quantity'])) {
                        throw new \DomainException('INSUFFICIENT_STOCK:' . $product->getTranslation('name'));
                    }
                }

                usort($digitalItems, fn ($a, $b) => (int) $a['product_id'] <=> (int) $b['product_id']);
                foreach ($digitalItems as $cartItem) {
                    $product = $cartItem->product;
                    Product::where('id', $product->id)->increment('num_of_sale', (int) $cartItem['quantity']);
                    app()->forgetInstance('kirb_single_product_' . $product->id);
                }

                $address = Address::with(['country', 'state', 'city'])->where('id', $carts[0]['address_id'])->first();

                $shippingAddress = [];
                if ($address != null) {
                    $shippingAddress['name']        = $authUser->name;
                    $shippingAddress['email']       = $authUser->email;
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
                $combined_order->user_id = $authUser->id;
                $combined_order->shipping_address = json_encode($shippingAddress);
                $combined_order->save();

                ksort($seller_products, SORT_NUMERIC);
                $couponsByCode = [];
                $referrersByCode = [];
                $affiliateActive = addon_is_activated('affiliate_system');
                $clubPointActive = addon_is_activated('club_point');

                foreach ($seller_products as $seller_product) {
                    usort($seller_product, fn ($a, $b) => (int) $a['product_id'] <=> (int) $b['product_id']);

                    $order = new Order;
                    $order->combined_order_id = $combined_order->id;
                    $order->user_id = $authUser->id;
                    $order->shipping_address = $combined_order->shipping_address;
                    $order->additional_info = $request->additional_info;
                    $order->payment_type = $request->payment_option;
                    $order->delivery_viewed = '0';
                    $order->payment_status_viewed = '0';
                    $order->code = $checkoutService->generateOrderCode();
                    $order->date = strtotime('now');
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
                        $order_detail->quantity = $qty;

                        if ($clubPointActive) {
                            $order_detail->earn_point = $product->earn_point;
                        }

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
                            $coupon_usage->user_id = $authUser->id;
                            $coupon_usage->coupon_id = $coupon->id;
                            $coupon_usage->save();
                        }
                    }

                    $combined_order->grand_total += $order->grand_total;
                    $order->save();
                }

                $combined_order->save();

                return $combined_order->id;
            }, 3);
        } catch (\DomainException $e) {
            $request->session()->forget('combined_order_id');
            if ($e->getMessage() === 'CART_EMPTY') {
                flash(translate('Your cart is empty'))->warning();
                return redirect()->route('home');
            }
            if (strpos($e->getMessage(), 'INSUFFICIENT_STOCK:') === 0) {
                $productName = substr($e->getMessage(), strlen('INSUFFICIENT_STOCK:'));
                flash(translate('The requested quantity is not available for ') . $productName)->warning();
                return redirect()->route('cart');
            }
            throw $e;
        }

        $request->session()->put('combined_order_id', $combinedOrderId);
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */


    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $user = Auth::user();
        if (!$user || !in_array($user->user_type, ['admin', 'staff'])) {
            abort(403, 'Unauthorized action.');
        }
        $order = Order::findOrFail($id);
        if ($order != null) {
            foreach ($order->commissionHistory as $commission) {
                if ($commission->seller_id && $commission->seller_earning > 0) {
                    $shop = \App\Models\Shop::where('user_id', $commission->seller_id)->first();
                    if ($shop) {
                        $shop->admin_to_pay = max(0, $shop->admin_to_pay - $commission->seller_earning);
                        $shop->save();
                    }
                }
            }
            $order->commissionHistory()->delete();
            foreach ($order->orderDetails as $key => $orderDetail) {
                try {
                    product_restock($orderDetail);
                } catch (\Exception $e) {
                }

                $orderDetail->delete();
            }
            $order->delete();
            flash(translate('Order has been deleted successfully'))->success();
        } else {
            flash(translate('Something went wrong'))->error();
        }
        return back();
    }

    public function bulk_order_delete(Request $request)
    {
        if ($request->id) {
            foreach ($request->id as $order_id) {
                $this->destroy($order_id);
            }
        }

        return 1;
    }

    public function order_details(Request $request)
    {
        $order = Order::findOrFail($request->order_id);
        $user = Auth::user();
        if (!$user || (!in_array($user->user_type, ['admin', 'staff']) && (int) $order->seller_id !== (int) $user->id && (int) $order->user_id !== (int) $user->id)) {
            abort(403, 'Unauthorized action.');
        }
        $order->save();
        return view('seller.order_details_seller', compact('order'));
    }

    public function update_delivery_status(Request $request)
    {
        $order = Order::findOrFail($request->order_id);
        $user = Auth::user();
        if (!$user || (!in_array($user->user_type, ['admin', 'staff']) && !($user->user_type == 'seller' && (int) $order->seller_id === (int) $user->id))) {
            abort(403, 'Unauthorized action.');
        }
        if (!$order->claimDeliveryStatus($request->status)) {
            // already final: repeating the same status is a no-op, changing it is refused
            return $request->status == $order->delivery_status ? 1 : 0;
        }
        $order->delivery_viewed = '0';
        $order->delivery_status = $request->status;
        $order->save();

        if ($request->status == 'cancelled' && $order->payment_type == 'wallet') {
            User::where('id', $order->user_id)->increment('balance', (float) $order->grand_total);
        }

        if ($request->status == 'cancelled') {
            (new CommissionController)->reverseCommission($order);
        }

        $referrersByCode = [];
        $affiliateActive = addon_is_activated('affiliate_system');

        if (Auth::user()->user_type == 'seller') {
            foreach ($order->orderDetails->where('seller_id', Auth::user()->id) as $key => $orderDetail) {
                if ($request->status == 'cancelled') {
                    product_restock($orderDetail);
                }

                $orderDetail->delivery_status = $request->status;
                $orderDetail->save();
            }
        } else {
            foreach ($order->orderDetails as $key => $orderDetail) {

                if ($request->status == 'cancelled') {
                    product_restock($orderDetail);
                }

                $orderDetail->delivery_status = $request->status;
                $orderDetail->save();

                if ($affiliateActive) {
                    if (($request->status == 'delivered' || $request->status == 'cancelled') &&
                        $orderDetail->product_referral_code
                    ) {

                        $no_of_delivered = 0;
                        $no_of_canceled = 0;

                        if ($request->status == 'delivered') {
                            $no_of_delivered = $orderDetail->quantity;
                        }
                        if ($request->status == 'cancelled') {
                            $no_of_canceled = $orderDetail->quantity;
                        }

                        $refCode = $orderDetail->product_referral_code;
                        if (!array_key_exists($refCode, $referrersByCode)) {
                            $referrersByCode[$refCode] = User::where('referral_code', $refCode)->first();
                        }
                        $referred_by_user = $referrersByCode[$refCode];

                        if ($referred_by_user) {
                            $affiliateController = new AffiliateController;
                            $affiliateController->processAffiliateStats($referred_by_user->id, 0, 0, $no_of_delivered, $no_of_canceled);
                        }
                    }
                }
            }
        }
        if (addon_is_activated('otp_system') && optional(SmsTemplate::where('identifier', 'delivery_status_change')->first())->status == 1) {
            try {
                SmsUtility::delivery_status_change(json_decode($order->shipping_address)->phone, $order);
            } catch (\Exception $e) {
            }
        }

        //sends Notifications to user
        NotificationUtility::sendNotification($order, $request->status);
        if (get_setting('google_firebase') == 1 && $order->user->device_token != null) {
            $request->device_token = $order->user->device_token;
            $request->title = "Order updated !";
            $status = str_replace("_", "", $order->delivery_status);
            $request->text = " Your order {$order->code} has been {$status}";

            $request->type = "order";
            $request->id = $order->id;
            $request->user_id = $order->user->id;

            NotificationUtility::sendFirebaseNotification($request);
        }


        if (addon_is_activated('delivery_boy')) {
            if (Auth::user()->user_type == 'delivery_boy') {
                $deliveryBoyController = new DeliveryBoyController;
                $deliveryBoyController->store_delivery_history($order);
            }
        }

        return 1;
    }

    public function update_tracking_code(Request $request)
    {
        $order = Order::findOrFail($request->order_id);
        $order->tracking_code = $request->tracking_code;
        $order->save();

        return 1;
    }

    public function update_payment_status(Request $request)
    {
        $order = Order::findOrFail($request->order_id);
        $user = Auth::user();
        if (!$user || (!in_array($user->user_type, ['admin', 'staff']) && !($user->user_type == 'seller' && (int) $order->seller_id === (int) $user->id))) {
            abort(403, 'Unauthorized action.');
        }
        $order->payment_status_viewed = '0';
        $order->save();

        if (Auth::user()->user_type == 'seller') {
            foreach ($order->orderDetails->where('seller_id', Auth::user()->id) as $key => $orderDetail) {
                $orderDetail->payment_status = $request->status;
                $orderDetail->save();
            }
        } else {
            foreach ($order->orderDetails as $key => $orderDetail) {
                $orderDetail->payment_status = $request->status;
                $orderDetail->save();
            }
        }

        $status = 'paid';
        foreach ($order->orderDetails as $key => $orderDetail) {
            if ($orderDetail->payment_status != 'paid') {
                $status = 'unpaid';
            }
        }
        $order->payment_status = $status;
        $order->save();


        if (
            $order->payment_status == 'paid' &&
            $order->commission_calculated == 0
        ) {
            calculateCommissionAffilationClubPoint($order);
        }

        //sends Notifications to user
        NotificationUtility::sendNotification($order, $request->status);
        if (get_setting('google_firebase') == 1 && $order->user->device_token != null) {
            $request->device_token = $order->user->device_token;
            $request->title = "Order updated !";
            $status = str_replace("_", "", $order->payment_status);
            $request->text = " Your order {$order->code} has been {$status}";

            $request->type = "order";
            $request->id = $order->id;
            $request->user_id = $order->user->id;

            NotificationUtility::sendFirebaseNotification($request);
        }


        if (addon_is_activated('otp_system') && optional(SmsTemplate::where('identifier', 'payment_status_change')->first())->status == 1) {
            try {
                SmsUtility::payment_status_change(json_decode($order->shipping_address)->phone, $order);
            } catch (\Exception $e) {
            }
        }
        return 1;
    }

    public function assign_delivery_boy(Request $request)
    {
        if (addon_is_activated('delivery_boy')) {

            $order = Order::findOrFail($request->order_id);
            $order->assign_delivery_boy = $request->delivery_boy;
            $order->delivery_history_date = date("Y-m-d H:i:s");
            $order->save();

            $delivery_history = \App\Models\DeliveryHistory::where('order_id', $order->id)
                ->where('delivery_status', $order->delivery_status)
                ->first();

            if (empty($delivery_history)) {
                $delivery_history = new \App\Models\DeliveryHistory;

                $delivery_history->order_id = $order->id;
                $delivery_history->delivery_status = $order->delivery_status;
                $delivery_history->payment_type = $order->payment_type;
            }
            $delivery_history->delivery_boy_id = $request->delivery_boy;

            $delivery_history->save();

            if (config('mail.username') != null && get_setting('delivery_boy_mail_notification') == '1') {
                $array['view'] = 'emails.invoice';
                $array['subject'] = translate('You are assigned to delivery an order. Order code') . ' - ' . $order->code;
                $array['from'] = config('mail.from.address');
                $array['order'] = $order;

                try {
                    Mail::to($order->delivery_boy->email)->queue(new InvoiceEmailManager($array));
                } catch (\Exception $e) {
                }
            }

            if (addon_is_activated('otp_system') && optional(SmsTemplate::where('identifier', 'assign_delivery_boy')->first())->status == 1) {
                try {
                    SmsUtility::assign_delivery_boy($order->delivery_boy->phone, $order->code);
                } catch (\Exception $e) {
                }
            }
        }

        return 1;
    }

    public function orderBulkExport(Request $request)
    {
        if($request->id){
          return Excel::download(new OrdersExport($request->id), 'orders.xlsx');
        }
        return back();
    }
}
