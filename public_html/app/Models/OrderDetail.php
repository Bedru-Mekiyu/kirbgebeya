<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDetail extends Model
{
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function pickup_point()
    {
        return $this->belongsTo(PickupPoint::class);
    }

    /**
     * Whether the buyer may still ask for their money back for this item. The same rule decides
     * whether the order page offers the button.
     */
    public function canRequestRefund(): bool
    {
        return $this->product !== null
            && $this->product->refundable != 0
            && $this->payment_status === 'paid'
            && $this->delivery_status === 'delivered'
            && now()->lte($this->created_at->copy()->addDays((int) get_setting('refund_request_time')))
            && !$this->refund_request()->exists();
    }

    /**
     * What the buyer paid for this item, without shipping. Orders from before the coupon was kept
     * per item (null) share it by price.
     */
    public function refundableAmount(): float
    {
        $discount = $this->coupon_discount;
        if ($discount === null) {
            $total = (float) static::where('order_id', $this->order_id)->sum('price');
            $discount = $total > 0 ? $this->order->coupon_discount * $this->price / $total : 0;
        }

        return round(max(0, min($this->price + $this->tax - $discount, (float) $this->order->grand_total)), 2);
    }

    public function refund_request()
    {
        return $this->hasOne(RefundRequest::class);
    }

    public function affiliate_log()
    {
        return $this->hasMany(AffiliateLog::class);
    }
}
