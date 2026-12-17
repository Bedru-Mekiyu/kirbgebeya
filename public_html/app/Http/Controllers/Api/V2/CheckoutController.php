<?php


namespace App\Http\Controllers\Api\V2;


use App\Models\Coupon;
use App\Models\CouponUsage;
use Illuminate\Http\Request;
use App\Models\Cart;
use App\Models\Product;

class CheckoutController
{
    public function apply_coupon_code(Request $request)
    {
        
        $coupon = Coupon::where('code', $request->coupon_code)->first(); 
        if ($coupon == null) {
            return response()->json([
                'result' => false,
                'message' => translate('Invalid coupon code!')
            ]);
        }
        $authUserId = (int) auth()->user()->id;
        $cart_items = Cart::with(kirb_product_cart_relations('product.', false))
            ->where('user_id', $authUserId)
            ->where('owner_id', $coupon->user_id)
            ->get();
        
        $coupon_discount = 0;
        if ($cart_items->isEmpty()) {
            return response()->json([
                'result' => false,
                'message' => translate('This coupon is not applicable to your cart products!')
            ]);
        }

        $in_range = strtotime(date('d-m-Y')) >= $coupon->start_date && strtotime(date('d-m-Y')) <= $coupon->end_date;

        if (!$in_range) {
            return response()->json([
                'result' => false,
                'message' => translate('Coupon expired!')
            ]);
        }

        $is_used = CouponUsage::where('user_id', $authUserId)->where('coupon_id', $coupon->id)->first() != null;

        if ($is_used) {
            return response()->json([
                'result' => false,
                'message' => translate('You already used this coupon!')
            ]);
        }


        $coupon_details = json_decode($coupon->details);
        

        if ($coupon->type == 'cart_base') {
            $subtotal = 0;
            $tax = 0;
            $shipping = 0;
            foreach ($cart_items as $key => $cartItem) {
                $product = $cartItem->product;
                if (!$product) {
                    continue;
                }
                $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                $tax += cart_product_tax($cartItem, $product,false) * $cartItem['quantity'];
                $shipping += $cartItem['shipping'] * $cartItem['quantity'];
            }
            $sum = $subtotal + $tax + $shipping;

            if ($sum >= $coupon_details->min_buy) {
                if ($coupon->discount_type == 'percent') {
                    $coupon_discount = ($sum * $coupon->discount) / 100;
                    if ($coupon_discount > $coupon_details->max_discount) {
                        $coupon_discount = $coupon_details->max_discount;
                    }
                } elseif ($coupon->discount_type == 'amount') {
                    $coupon_discount = $coupon->discount;
                }
                $coupon_discount = min((float) $coupon_discount, $sum);
            }
        } elseif ($coupon->type == 'product_base') {
            
            foreach ($cart_items as $key => $cartItem) {
                $product = $cartItem->product;
                if (!$product) {
                    continue;
                }
                foreach ($coupon_details as $key => $coupon_detail) {
                    if ($coupon_detail->product_id == $cartItem['product_id']) {
                        $itemTotal = cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                        if ($coupon->discount_type == 'percent') {
                            $coupon_discount += min($itemTotal * $coupon->discount / 100, $itemTotal);
                        } elseif ($coupon->discount_type == 'amount') {
                            $coupon_discount += min($coupon->discount * $cartItem['quantity'], $itemTotal);
                        }
                    }
                }
            }
            
        } 

        if($coupon_discount>0){
            Cart::where('user_id', $authUserId)->where('owner_id', $coupon->user_id)->update([
                'discount' => $coupon_discount / count($cart_items),
                'coupon_code' => $request->coupon_code,
                'coupon_applied' => 1
            ]);
            if (function_exists('forget_user_cart_cache')) {
                forget_user_cart_cache($authUserId);
            }

            return response()->json([
                'result' => true,
                'message' => translate('Coupon Applied')
            ]);
        }else{
            return response()->json([
                'result' => false,
                'message' => translate('This coupon is not applicable to your cart products!')
            ]);
        }

    }


    public function remove_coupon_code(Request $request)
    {
        $authUserId = (int) auth()->user()->id;
        Cart::where('user_id', $authUserId)->update([
            'discount' => 0.00,
            'coupon_code' => "",
            'coupon_applied' => 0
        ]);
        if (function_exists('forget_user_cart_cache')) {
            forget_user_cart_cache($authUserId);
        }

        return response()->json([
            'result' => true,
            'message' => translate('Coupon Removed')
        ]);
    }
}
