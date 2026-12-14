<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Category;
use App\Models\Cart;
use App\Models\Coupon;
use Auth;
use App\Utility\CartUtility;
use Session;
use Cookie;

class CartController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->user() != null) {
            $user_id = Auth::user()->id;
            $tempUserId = $request->session()->get('temp_user_id');
            if ($tempUserId) {
                Cart::where('temp_user_id', $tempUserId)
                    ->update(
                        [
                            'user_id' => $user_id,
                            'temp_user_id' => null
                        ]
                    );
                if (function_exists('forget_user_cart_cache')) {
                    forget_user_cart_cache($user_id, $tempUserId);
                }
                Session::forget('temp_user_id');
            }
            $carts = get_user_cart();
        } else {
            $carts = get_user_cart();
        }

        return view('frontend.view_cart', compact('carts'));
    }

    public function showCartModal(Request $request)
    {
        $product = Product::with(kirb_product_cart_relations())->findOrFail($request->id);
        return view('frontend.'.get_setting('homepage_select').'.partials.addToCart', compact('product'));
    }

    public function showCartModalAuction(Request $request)
    {
        $product = Product::findOrFail($request->id);
        return view('auction.frontend.addToCartAuction', compact('product'));
    }

    public function addToCart(Request $request)
    {
        $request->validate(['id' => 'nullable|integer', 'quantity' => 'nullable|integer']);
        $authUser = auth()->user();
        if ($authUser == null && !$request->session()->get('temp_user_id')) {
            $request->session()->put('temp_user_id', bin2hex(random_bytes(10)));
        }

        $check_auction_in_cart = addon_is_activated('auction')
            ? CartUtility::check_auction_in_cart(get_user_cart())
            : false;
        $product = Product::with(kirb_product_cart_relations('', false))->find($request->id);
        $carts = array();
        if ($product == null) {
            return array(
                'status' => 0,
                'cart_count' => 0,
                'modal_view' => view('frontend.'.get_setting('homepage_select').'.partials.outOfStockCart')->render(),
                'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
            );
        }
        
        if($check_auction_in_cart && $product->auction_product == 0) {
            return array(
                'status' => 0,
                'cart_count' => count($carts),
                'modal_view' => view('frontend.'.get_setting('homepage_select').'.partials.removeAuctionProductFromCart')->render(),
                'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
            );
        }
        
        $quantity = $request['quantity'];

        if ($quantity < $product->min_qty) {
            return array(
                'status' => 0,
                'cart_count' => count($carts),
                'modal_view' => view('frontend.'.get_setting('homepage_select').'.partials.minQtyNotSatisfied', ['min_qty' => $product->min_qty])->render(),
                'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
            );
        }

        //check the color enabled or disabled for the product
        $str = CartUtility::create_cart_variant($product, $request->all());
        $product_stock = $product->stocks->where('variant', $str)->first();
        if ($product_stock == null && $product->digital == 0) {
            return array(
                'status' => 0,
                'cart_count' => count($carts),
                'modal_view' => view('frontend.'.get_setting('homepage_select').'.partials.outOfStockCart')->render(),
                'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
            );
        }

        if($authUser != null) {
            $user_id = $authUser->id;
            $cart = Cart::firstOrNew([
                'variation' => $str,
                'user_id' => $user_id,
                'product_id' => $request['id']
            ]);
        } else {
            $temp_user_id = $request->session()->get('temp_user_id');
            $cart = Cart::firstOrNew([
                'variation' => $str,
                'temp_user_id' => $temp_user_id,
                'product_id' => $request['id']
            ]);
        }

        if ($cart->exists && $product->digital == 0) {
            if ($product->auction_product == 1 && ($cart->product_id == $product->id)) {
                return array(
                    'status' => 0,
                    'cart_count' => count($carts),
                    'modal_view' => view('frontend.'.get_setting('homepage_select').'.partials.auctionProductAlredayAddedCart')->render(),
                    'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
                );
            }
            if ($product_stock->qty < $cart->quantity + $request['quantity']) {
                return array(
                    'status' => 0,
                    'cart_count' => count($carts),
                    'modal_view' => view('frontend.'.get_setting('homepage_select').'.partials.outOfStockCart')->render(),
                    'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
                );
            }
            $quantity = $cart->quantity + $request['quantity'];
        }

        $price = CartUtility::get_price($product, $product_stock, $request->quantity);
        $tax = CartUtility::tax_calculation($product, $price);
        
        CartUtility::save_cart_data($cart, $product, $price, $tax, $quantity);

        // Buy Now goes straight to the cart page, so it needs neither the "added to cart" pop-up
        // (which also queries related products) nor the header cart: skip rendering them.
        if ($request->boolean('buy_now')) {
            return array('status' => 1);
        }

        $carts = get_user_cart();

        return array(
            'status' => 1,
            'cart_count' => count($carts),
            'modal_view' => view('frontend.'.get_setting('homepage_select').'.partials.addedToCart', compact('product', 'cart'))->render(),
            'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
        );
    }

    //removes from Cart
    public function removeFromCart(Request $request)
    {
        $authUser = auth()->user();
        if ($authUser != null) {
            $cart = Cart::where('id', $request->id)->where('user_id', $authUser->id)->first();
        } else {
            $temp_user_id = $request->session()->get('temp_user_id');
            $cart = $temp_user_id ? Cart::where('id', $request->id)->where('temp_user_id', $temp_user_id)->first() : null;
        }
        if ($cart) {
            $cart->delete();
        }
        $carts = get_user_cart();
        $this->revalidateAppliedCoupons($carts);
        $carts = get_user_cart();

        return array(
            'cart_count' => count($carts),
            'cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart_details', compact('carts'))->render(),
            'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
        );
    }

    //updated the quantity for a cart item
    public function updateQuantity(Request $request)
    {
        $authUser = auth()->user();
        if ($authUser != null) {
            $cartItem = Cart::where('id', $request->id)->where('user_id', $authUser->id)->firstOrFail();
        } else {
            $temp_user_id = $request->session()->get('temp_user_id');
            $cartItem = Cart::where('id', $request->id)->where('temp_user_id', $temp_user_id)->firstOrFail();
        }

        if ($cartItem['id'] == $request->id) {
            $product = Product::with(kirb_product_cart_relations('', false))->find($cartItem['product_id']);
            $product_stock = $product ? $product->stocks->where('variant', $cartItem['variation'])->first() : null;
            if ($product && $product_stock) {
                $quantity = $product_stock->qty;
                $price = $product_stock->price;

                //discount calculation
                $discount_applicable = false;

                if ($product->discount_start_date == null) {
                    $discount_applicable = true;
                } elseif (
                    strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
                    strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
                ) {
                    $discount_applicable = true;
                }

                if ($discount_applicable) {
                    if ($product->discount_type == 'percent') {
                        $price -= ($price * $product->discount) / 100;
                    } elseif ($product->discount_type == 'amount') {
                        $price -= $product->discount;
                    }
                }

                if ($quantity >= $request->quantity) {
                    if ($request->quantity >= $product->min_qty) {
                        $cartItem['quantity'] = $request->quantity;
                    }
                }

                if ($product->wholesale_product) {
                    $wholesalePrice = $product_stock->wholesalePrices->where('min_qty', '<=', $request->quantity)->where('max_qty', '>=', $request->quantity)->first();
                    if ($wholesalePrice) {
                        $price = $wholesalePrice->price;
                    }
                }

                $cartItem['price'] = $price;
                $cartItem->save();
            }
        }

        $carts = get_user_cart();
        $this->revalidateAppliedCoupons($carts);
        $carts = get_user_cart();

        return array(
            'cart_count' => count($carts),
            'cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart_details', compact('carts'))->render(),
            'nav_cart_view' => view('frontend.'.get_setting('homepage_select').'.partials.cart')->render(),
        );
    }

    /**
     * Re-validate applied coupons after cart items are removed or quantities change
     * so minimum spend requirements cannot be bypassed.
     */
    protected function revalidateAppliedCoupons($carts): void
    {
        if ($carts->isEmpty()) {
            return;
        }

        $authUser = auth()->user();
        foreach ($carts->groupBy('owner_id') as $ownerCarts) {
            $appliedItem = $ownerCarts->first(fn ($item) => !empty($item->coupon_applied) && !empty($item->coupon_code));
            if (!$appliedItem) {
                continue;
            }

            $coupon = Coupon::where('code', $appliedItem->coupon_code)->first();
            if (!$coupon) {
                $this->clearCouponFromCarts($ownerCarts);
                continue;
            }

            $couponDetails = json_decode($coupon->details);

            if ($coupon->type === 'cart_base' || $coupon->type === 'welcome_base') {
                $subtotal = 0;
                $tax = 0;
                $shipping = 0;
                foreach ($ownerCarts as $cartItem) {
                    $product = $cartItem->product;
                    if (!$product) {
                        continue;
                    }
                    $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem->quantity;
                    $tax += cart_product_tax($cartItem, $product, false) * $cartItem->quantity;
                    $shipping += $cartItem->shipping_cost;
                }
                $sum = $subtotal + $tax + $shipping;

                $minBuy = $coupon->type === 'cart_base'
                    ? (float) ($couponDetails->min_buy ?? 0)
                    : (float) ($authUser?->userCoupon?->min_buy ?? 0);

                if ($sum < $minBuy) {
                    $this->clearCouponFromCarts($ownerCarts);
                    continue;
                }

                $couponDiscount = 0;
                if ($coupon->type === 'cart_base') {
                    if ($coupon->discount_type === 'percent') {
                        $couponDiscount = ($sum * $coupon->discount) / 100;
                        $maxDiscount = (float) ($couponDetails->max_discount ?? $couponDiscount);
                        if ($couponDiscount > $maxDiscount) {
                            $couponDiscount = $maxDiscount;
                        }
                    } elseif ($coupon->discount_type === 'amount') {
                        $couponDiscount = $coupon->discount;
                    }
                } elseif ($authUser && $authUser->userCoupon) {
                    $userCoupon = $authUser->userCoupon;
                    $couponDiscount = $userCoupon->discount_type === 'percent'
                        ? (($sum * $userCoupon->discount) / 100)
                        : $userCoupon->discount;
                }

                $perItemDiscount = $ownerCarts->count() > 0 ? ($couponDiscount / $ownerCarts->count()) : 0;
                foreach ($ownerCarts as $cartItem) {
                    $cartItem->update(['discount' => $perItemDiscount]);
                }
            } elseif ($coupon->type === 'product_base' && is_array($couponDetails)) {
                foreach ($ownerCarts as $cartItem) {
                    $product = $cartItem->product;
                    if (!$product) {
                        continue;
                    }
                    $itemDiscount = 0;
                    foreach ($couponDetails as $detail) {
                        if ($detail->product_id == $cartItem->product_id) {
                            if ($coupon->discount_type === 'percent') {
                                $itemDiscount += (cart_product_price($cartItem, $product, false, false) * $coupon->discount / 100) * $cartItem->quantity;
                            } elseif ($coupon->discount_type === 'amount') {
                                $itemDiscount += $coupon->discount * $cartItem->quantity;
                            }
                        }
                    }
                    $cartItem->update([
                        'discount' => $itemDiscount,
                        'coupon_applied' => $itemDiscount > 0 ? 1 : 0,
                        'coupon_code' => $itemDiscount > 0 ? $coupon->code : null,
                    ]);
                }
            }
        }
    }

    protected function clearCouponFromCarts($carts): void
    {
        foreach ($carts as $cartItem) {
            $cartItem->update([
                'discount' => 0,
                'coupon_code' => null,
                'coupon_applied' => 0,
            ]);
        }
    }
}
