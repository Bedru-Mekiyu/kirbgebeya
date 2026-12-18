<?php

namespace App\Models;

use App\Utility\NotificationUtility;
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
            $current = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            // a payment may have arrived since this order was read; the refund and payout depend on it
            foreach (['payment_status', 'commission_calculated'] as $field) {
                $this->$field = $current->$field;
                $this->syncOriginalAttribute($field);
            }
            if (in_array($current->delivery_status, self::FINAL_DELIVERY_STATUSES)) {
                $this->delivery_status = $current->delivery_status;
                return false;
            }
            static::whereKey($this->getKey())->update(['delivery_status' => $status]);

            return true;
        });
    }

    /**
     * A cancelled order must not keep the customer's money. A wallet payment goes straight back; any
     * other payment has to be sent back by hand, so an admin is told. Does nothing when nothing was
     * paid. Call it once: after claimDeliveryStatus() returned true, or when a payment arrives late.
     */
    public function returnPaymentAfterCancel(): void
    {
        if ($this->payment_status !== 'paid') {
            return;
        }
        if ($this->payment_type === 'wallet') {
            User::where('id', $this->user_id)->increment('balance', (float) $this->grand_total);
            return;
        }
        NotificationUtility::sendRefundNeeded($this);
    }

    /** Cancelled, paid outside the wallet, and nobody has sent the money back yet. */
    public function needsRefund(): bool
    {
        return $this->delivery_status === 'cancelled' && $this->payment_status === 'paid'
            && $this->payment_type !== 'wallet' && $this->refunded_at === null;
    }

    public function scopeAwaitingRefund($query)
    {
        return $query->where('delivery_status', 'cancelled')->where('payment_status', 'paid')
            ->where('payment_type', '!=', 'wallet')->whereNull('refunded_at');
    }

    /** The buyer, or the clean-up of unpaid orders, cancels: only while pending and unpaid. */
    public function cancelUnpaid(): bool
    {
        return DB::transaction(function () {
            $order = static::whereKey($this->getKey())->lockForUpdate()->first();
            if (!$order || $order->delivery_status !== 'pending' || $order->payment_status !== 'unpaid') {
                return false;
            }
            $order->delivery_status = 'cancelled';
            $order->save();
            foreach ($order->orderDetails as $orderDetail) {
                product_restock($orderDetail);
                $orderDetail->delivery_status = 'cancelled';
                $orderDetail->save();
            }

            return true;
        });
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
