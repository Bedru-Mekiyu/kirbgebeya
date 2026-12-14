<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuctionProductBid extends Model
{
    /** Why this bid cannot be taken, or null when it can. */
    /** Why this person may not buy this auction item, or null when they won it and have not bought it yet. */
    public static function purchaseRefusal(Product $product, ?int $userId, $quantity = 1): ?string
    {
        if (!$product->published || !$product->auction_end_date || strtotime('now') <= $product->auction_end_date) {
            return translate('Bidding is still open. Only the winner can buy this after the auction closes.');
        }
        $winner = self::where('product_id', $product->id)->orderByDesc('amount')->orderBy('id')->value('user_id');
        if ($userId === null || (int) $winner !== $userId) {
            return translate('Only the winner of this auction can buy it.');
        }
        if ((int) $quantity !== 1) {
            return translate('An auction item can only be bought once.');
        }
        $bought = OrderDetail::where('product_id', $product->id)->where('delivery_status', '!=', 'cancelled')
            ->whereHas('order', fn ($order) => $order->where('user_id', $userId))->exists();

        return $bought ? translate('You have already bought this auction item.') : null;
    }

    public static function refusal($productId, $amount): ?string
    {
        $product = is_numeric($productId) ? Product::find($productId) : null;
        if (!$product || !$product->auction_product || !$product->published) {
            return translate('This product is not up for auction.');
        }
        $now = strtotime('now');
        if (($product->auction_start_date && $now < $product->auction_start_date) || ($product->auction_end_date && $now > $product->auction_end_date)) {
            return translate('This auction is not open.');
        }
        $highest = self::where('product_id', $product->id)->max('amount');
        $lowest = $highest === null ? (float) $product->starting_bid : (float) $highest + 1;
        if (!is_numeric($amount) || (float) $amount < $lowest) {
            return translate('Your bid is too low.') . ' ' . single_price($lowest);
        }

        return null;
    }

    public function product(){
    	return $this->belongsTo(Product::class);
    }
    
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
