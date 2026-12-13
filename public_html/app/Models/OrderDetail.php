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

    public function refund_request()
    {
        return $this->hasOne(RefundRequest::class);
    }

    public function affiliate_log()
    {
        return $this->hasMany(AffiliateLog::class);
    }
}
