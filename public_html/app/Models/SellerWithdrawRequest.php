<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerWithdrawRequest extends Model
{
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    /** Why this seller cannot ask for this amount now, or null when they can. */
    public static function refusal(User $seller, $amount): ?string
    {
        $pending = (float) static::where('user_id', $seller->id)->where('status', '0')->sum('amount');
        $available = max(0, (float) $seller->shop->admin_to_pay - $pending);
        $minimum = (float) get_setting('minimum_seller_amount_withdraw', 0);

        if (!is_numeric($amount) || (float) $amount <= 0) {
            return translate('Enter an amount greater than zero.');
        }
        if ((float) $amount < $minimum) {
            return translate('The minimum withdrawal is') . ' ' . single_price($minimum) . '.';
        }
        if ((float) $amount > $available) {
            return translate('You can withdraw up to') . ' ' . single_price($available) . '.';
        }

        return null;
    }
}
