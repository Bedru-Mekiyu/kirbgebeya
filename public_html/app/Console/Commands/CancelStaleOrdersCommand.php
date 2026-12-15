<?php

namespace App\Console\Commands;

use App\Http\Controllers\Payment\ChapaController;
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
                    if ($this->mayHaveBeenPaid($candidate)) {
                        continue;
                    }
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

    /**
     * A customer can pay at Chapa and never come back to the shop, so before giving the stock away ask
     * Chapa. A confirmed payment marks the order paid; if Chapa cannot be reached the order is kept for the next run.
     */
    private function mayHaveBeenPaid(Order $order): bool
    {
        if ($order->payment_type !== 'chapa') {
            return false;
        }
        $details = json_decode((string) $order->payment_details, true);
        $refs = array_filter(array_unique(array_merge(
            [$order->tx_ref],
            is_array($details) && is_array($details['tx_refs'] ?? null) ? $details['tx_refs'] : []
        )));

        foreach ($refs as $ref) {
            try {
                $result = app(ChapaController::class)->settle((string) $ref, 'cleanup');
            } catch (\Throwable $e) {
                report($e);

                return true;
            }
            if (in_array($result, ['paid', 'already_paid', 'verify_unavailable'], true)) {
                return true;
            }
        }

        return false;
    }
}
