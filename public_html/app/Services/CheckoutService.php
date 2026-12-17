<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CheckoutService
{
    /**
     * Generate a collision-resistant order code even under high checkout concurrency.
     */
    public function generateOrderCode(): string
    {
        return date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    /** Last check of a cart line: whatever wrote it, it must not lower the total of an order. */
    public function canBeOrdered($cartItem): bool
    {
        return (int) $cartItem['quantity'] >= 1 && (float) $cartItem['shipping_cost'] >= 0 && (float) $cartItem['discount'] >= 0
            && cart_product_price($cartItem, $cartItem->product, false, false) >= 0
            && cart_product_tax($cartItem, $cartItem->product, false) >= 0;
    }

    /** An order never costs less than nothing; the shop would owe the buyer money. */
    public function payableTotal($total): float
    {
        return max(0.0, (float) $total);
    }

    /**
     * Atomically verify and decrement stock for a product variant inside an active transaction.
     */
    public function decrementStockAtomic(Product $product, ?string $variation, int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $stockQuery = ProductStock::where('product_id', $product->id);
        if ($variation === null || $variation === '') {
            $stockQuery->where(function ($query) {
                $query->where('variant', '')->orWhereNull('variant');
            });
        } else {
            $stockQuery->where('variant', $variation);
        }

        $productStock = $stockQuery->lockForUpdate()->first();
        if (!$productStock || (int) $productStock->qty < $quantity) {
            return false;
        }

        $productStock->qty = (int) $productStock->qty - $quantity;
        $productStock->save();

        Product::where('id', $product->id)->update([
            'current_stock' => DB::raw('CASE WHEN current_stock >= ' . $quantity . ' THEN current_stock - ' . $quantity . ' ELSE 0 END'),
            'num_of_sale' => DB::raw('num_of_sale + ' . $quantity),
        ]);
        app()->forgetInstance('kirb_single_product_' . $product->id);

        return true;
    }

    /**
     * Atomically verify and debit a user's wallet balance inside an active transaction.
     */
    public function debitWalletAtomic(int $userId, float $amount): bool
    {
        $normalizedAmount = round($amount, 2);
        if ($normalizedAmount < 0) {
            return false;
        }
        if ($normalizedAmount === 0.0) {
            return true;
        }

        $user = User::where('id', $userId)->lockForUpdate()->first();
        if (!$user || round((float) $user->balance, 2) < $normalizedAmount) {
            return false;
        }

        $user->balance = round((float) $user->balance - $normalizedAmount, 2);
        $user->save();

        return true;
    }
}
