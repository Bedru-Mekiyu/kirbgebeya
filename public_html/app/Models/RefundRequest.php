<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefundRequest extends Model
{
    /** Requests made before the coupon was taken off ask for more than was paid. */
    public function amountToPay(): float
    {
        $detail = $this->orderDetail;

        return $detail && $detail->order ? min((float) $this->refund_amount, $detail->refundableAmount()) : (float) $this->refund_amount;
    }

    public function orderDetail()
    {
        return $this->belongsTo(OrderDetail::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
