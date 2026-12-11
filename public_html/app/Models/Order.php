<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    public const FINAL_DELIVERY_STATUSES = ['delivered', 'cancelled'];

    /**
     * Moves the order to $status unless it is already delivered or cancelled. The row is
     * locked, so of two simultaneous requests only one gets true and runs the refunds,
     * restocking and payouts that go with the change.
     */
    public function claimDeliveryStatus($status): bool
    {
        return DB::transaction(function () use ($status) {
            $current = static::whereKey($this->getKey())->lockForUpdate()->value('delivery_status');
            if (in_array($current, self::FINAL_DELIVERY_STATUSES)) {
                $this->delivery_status = $current;
                return false;
            }
            static::whereKey($this->getKey())->update(['delivery_status' => $status]);

            return true;
        });
    }

    public function orderDetails()
    {
        return $this->hasMany(OrderDetail::class);
    }

    public function refund_requests()
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shop()
    {
        return $this->hasOne(Shop::class, 'user_id', 'seller_id');
    }

    public function pickup_point()
    {
        return $this->belongsTo(PickupPoint::class);
    }

    public function carrier()
    {
        return $this->belongsTo(Carrier::class);
    }

    public function affiliate_log()
    {
        return $this->hasMany(AffiliateLog::class);
    }

    public function club_point()
    {
        return $this->hasMany(ClubPoint::class);
    }

    public function delivery_boy()
    {
        return $this->belongsTo(User::class, 'assign_delivery_boy', 'id');
    }

    public function proxy_cart_reference_id()
    {
        return $this->hasMany(ProxyPayment::class)->select('reference_id');
    }

    public function commissionHistory()
    {
        return $this->hasOne(CommissionHistory::class);
    }
}
