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

    /**
     * Gives the money of a cancelled wallet order back, if it was ever taken. Call it only after
     * claimDeliveryStatus() returned true, so that it runs once.
     */
    public function refundWalletPayment(): void
    {
        if ($this->payment_type === 'wallet' && $this->payment_status === 'paid') {
            User::where('id', $this->user_id)->increment('balance', (float) $this->grand_total);
        }
    }

    public const DELIVERY_STATUSES = ['pending', 'confirmed', 'picked_up', 'on_the_way', 'delivered', 'cancelled'];

    /**
     * A seller collects the money only for cash and manual payments. Any other order is paid through
     * the platform, so marking it paid by hand would credit the seller money nobody received.
     */
    public function sellerMayChangePayment(): bool
    {
        if (!self::sellersManageOrders()) {
            return false;
        }

        $collectedBySeller = $this->payment_type == 'cash_on_delivery'
            || (addon_is_activated('offline_payment') && $this->manual_payment == 1);

        return $collectedBySeller && $this->payment_status != 'paid';
    }

    /** When admin manages sellers' orders, only admin may move them on. */
    public static function sellersManageOrders(): bool
    {
        return (int) get_setting('product_manage_by_admin') !== 1;
    }

    /** A buyer may send proof of payment only while the order still waits for money. */
    public function acceptsPaymentDetails(): bool
    {
        return in_array(strtolower((string) $this->payment_status), ['unpaid', 'submitted'], true)
            && $this->delivery_status != 'cancelled';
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
