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
