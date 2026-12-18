<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Carrier;
use App\Models\Country;
use App\Models\PickupPoint;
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

    /**
     * The rules every order has to meet, on the website and in the app: a buyer who is not suspended,
     * products that are for sale, an address of the buyer, and a shipping cost worked out here and
     * not taken from the cart. Returns the address; a cart of downloads may have none.
     *
     * @throws \DomainException with a code that refusal() explains
     */
    public function prepare(User $buyer, $carts): ?Address
    {
        if ($buyer->banned) {
            throw new \DomainException('BUYER_SUSPENDED');
        }

        $needsDelivery = false;
        foreach ($carts as $cartItem) {
            if (!$cartItem->product || !$cartItem->product->canBeBought()) {
                throw new \DomainException('NOT_FOR_SALE:' . optional($cartItem->product)->getTranslation('name'));
            }
            $needsDelivery = $needsDelivery || (int) $cartItem->product->digital !== 1;
        }

        $address = Address::with(['country', 'state', 'city'])
            ->where('user_id', $buyer->id)
            ->find($carts->pluck('address_id')->filter()->first());
        if ($needsDelivery && !$address) {
            throw new \DomainException('NO_ADDRESS');
        }

        $this->applyShipping($carts, $address);

        return $address;
    }

    /** Sets delivery type and cost on the cart lines as the delivery page would, without saving them. */
    private function applyShipping($carts, ?Address $address): void
    {
        $to = ['country_id' => optional($address)->country_id, 'city_id' => optional($address)->city_id];
        $byCarrier = get_setting('shipping_type') === 'carrier_wise_shipping';

        foreach ($carts as $key => $cartItem) {
            if ((int) $cartItem->product->digital === 1) {
                $cartItem['shipping_type'] = $cartItem['shipping_type'] ?: 'home_delivery';
                $cartItem['shipping_cost'] = 0;
            } elseif ($cartItem['shipping_type'] === 'pickup_point') {
                if (get_setting('pickup_point') != 1 || !PickupPoint::isActive()->whereKey($cartItem['pickup_point'])->exists()) {
                    throw new \DomainException('NO_DELIVERY');
                }
                $cartItem['shipping_cost'] = 0;
            } elseif ($byCarrier) {
                $carriers = $this->carriersFor($to['country_id']);
                // where no carrier delivers, the delivery page offers none and lets the order through
                if ($carriers && !in_array((int) $cartItem['carrier_id'], $carriers, true)) {
                    throw new \DomainException('NO_DELIVERY');
                }
                $cartItem['shipping_type'] = 'carrier';
                $cartItem['carrier_id'] = $carriers ? $cartItem['carrier_id'] : null;
                $cartItem['shipping_cost'] = getShippingCost($carts, $key, $to, $cartItem['carrier_id']);
            } else {
                $cartItem['shipping_type'] = 'home_delivery';
                $cartItem['shipping_cost'] = getShippingCost($carts, $key, $to);
            }
        }
    }

    /** @return int[] the carriers the delivery page offers for this country */
    private function carriersFor($countryId): array
    {
        $zone = Country::whereKey($countryId)->value('zone_id');

        return Carrier::active()->where(function ($query) use ($zone) {
            $query->where('free_shipping', 1)
                ->orWhereHas('carrier_range_prices', fn ($price) => $price->where('zone_id', $zone));
        })->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** The address as it is kept on the order. The order pages read every one of these fields. */
    public function shippingAddress(User $buyer, ?Address $address): array
    {
        $shippingAddress = [
            'name' => $buyer->name,
            'email' => $buyer->email,
            'address' => optional($address)->address ?? '',
            'country' => optional(optional($address)->country)->name ?? optional($address)->country_id ?? '',
            'state' => optional(optional($address)->state)->name ?? optional($address)->state_id ?? '',
            'city' => optional(optional($address)->city)->name ?? optional($address)->city_id ?? '',
            'postal_code' => optional($address)->postal_code,
            'phone' => $address ? $address->phone : $buyer->phone,
        ];
        if ($address && ($address->latitude || $address->longitude)) {
            $shippingAddress['lat_lang'] = $address->latitude . ',' . $address->longitude;
        }

        return $shippingAddress;
    }

    /**
     * Why prepare() refused the cart.
     *
     * @return array{message: string, route: string}|null the text and the page where it can be put right
     */
    public function refusal(\DomainException $e): ?array
    {
        [$code, $product] = explode(':', $e->getMessage(), 2) + [1 => ''];

        return match ($code) {
            'BUYER_SUSPENDED' => ['message' => translate('You are banned'), 'route' => 'home'],
            'NOT_FOR_SALE' => ['message' => trim(translate('This product is not available now. Please remove it from your cart.') . ' ' . $product), 'route' => 'cart'],
            'NO_ADDRESS' => ['message' => translate('Please add shipping address'), 'route' => 'checkout.shipping_info'],
            'NO_DELIVERY' => ['message' => translate('Please choose a delivery option'), 'route' => 'checkout.shipping_info'],
            'WALLET_TOO_LOW' => ['message' => translate('Insufficient wallet balance'), 'route' => 'cart'],
            default => null,
        };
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
