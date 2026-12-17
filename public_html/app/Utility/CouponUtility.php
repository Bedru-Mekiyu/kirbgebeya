<?php

namespace App\Utility;

use App\Models\Coupon;

class CouponUtility
{
    /**
     * Works out applied coupons again from what is in the cart now, so that removing items (on the site
     * or in the app) cannot keep a discount whose minimum spend is no longer met. Run it after a cart
     * change and again before an order takes the discount.
     */
    public static function revalidate($carts): void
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
                self::clearCouponFromCarts($ownerCarts);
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
                    self::clearCouponFromCarts($ownerCarts);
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

                // never more than what the seller's part of the cart costs
                $couponDiscount = min((float) $couponDiscount, max(0, $sum));

                $perItemDiscount = $ownerCarts->count() > 0 ? ($couponDiscount / $ownerCarts->count()) : 0;
                foreach ($ownerCarts as $cartItem) {
                    $cartItem->update(['discount' => $perItemDiscount, 'coupon_code' => $coupon->code, 'coupon_applied' => 1]);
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
                    $itemDiscount = min($itemDiscount, cart_product_price($cartItem, $product, false, false) * $cartItem->quantity);
                    $cartItem->update([
                        'discount' => $itemDiscount,
                        'coupon_applied' => $itemDiscount > 0 ? 1 : 0,
                        'coupon_code' => $itemDiscount > 0 ? $coupon->code : null,
                    ]);
                }
            }
        }
    }

    private static function clearCouponFromCarts($carts): void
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
