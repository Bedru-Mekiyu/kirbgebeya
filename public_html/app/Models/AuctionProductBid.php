<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuctionProductBid extends Model
{
    /** Why this bid cannot be taken, or null when it can. */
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
