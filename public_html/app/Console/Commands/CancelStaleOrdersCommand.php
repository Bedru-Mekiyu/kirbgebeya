<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An order made with an online payment holds its stock from the moment it is placed.
 * When the customer never finishes paying, give the stock back, as the customer's own cancel does.
 */
class CancelStaleOrdersCommand extends Command
{
    protected $signature = 'kirb:cancel-stale-orders {--hours=48 : cancel online payments left unpaid this long}';

    protected $description = 'Cancel online-payment orders that were never paid, and return their stock';

    public function handle(): int
    {
        $cutoff = now()->subHours(max(1, (int) $this->option('hours')));
        $cancelled = 0;

        $query = Order::where('payment_status', 'unpaid')
            ->where('delivery_status', 'pending')
            ->whereNotIn('payment_type', ['cash_on_delivery', 'offline_payment', 'wallet']);
        // these columns come with the bank transfer and point of sale add-ons
        if (Schema::hasColumn('orders', 'manual_payment')) {
            $query->where(fn ($q) => $q->whereNull('manual_payment')->orWhere('manual_payment', 0));
        }
        if (Schema::hasColumn('orders', 'order_from')) {
            $query->where(fn ($q) => $q->whereNull('order_from')->orWhere('order_from', '!=', 'pos'));
        }
        $query
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use (&$cancelled) {
                foreach ($orders as $candidate) {
                    DB::transaction(function () use ($candidate, &$cancelled) {
                        // look again under a lock: a payment may have arrived a moment ago
                        $order = Order::whereKey($candidate->id)->lockForUpdate()->first();
                        if (!$order || $order->payment_status !== 'unpaid' || $order->delivery_status !== 'pending') {
                            return;
                        }
                        $order->delivery_status = 'cancelled';
                        $order->save();
                        foreach ($order->orderDetails as $detail) {
                            product_restock($detail);
                            $detail->delivery_status = 'cancelled';
                            $detail->save();
                        }
                        $cancelled++;
                    });
                }
            });

        $this->info("Cancelled {$cancelled} unpaid online order(s).");

        return self::SUCCESS;
    }
}
