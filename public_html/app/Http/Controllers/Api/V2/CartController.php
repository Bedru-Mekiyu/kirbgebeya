<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\Cart;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Utility\CartUtility;
use App\Utility\NagadUtility;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function summary(Request $request)
    {
        $actor = $this->resolveCartActor($request);
        $cartRelations = kirb_product_cart_relations('product.', false);
        $items = ($actor['user_id'] !== null)
            ? Cart::with($cartRelations)->where('user_id', $actor['user_id'])->get()
            : ($actor['temp_user_id'] !== null ? Cart::with($cartRelations)->where('temp_user_id', $actor['temp_user_id'])->get() : collect());

        if ($items->isEmpty()) {
            return response()->json([
                'sub_total' => format_price(0.00),
                'tax' => format_price(0.00),
                'shipping_cost' => format_price(0.00),
                'discount' => format_price(0.00),
                'grand_total' => format_price(0.00),
                'grand_total_value' => 0.00,
                'coupon_code' => "",
                'coupon_applied' => false,
            ]);
        }

        $subtotal = 0.00;
        $tax = 0.00;
        foreach ($items as $cartItem) {
            $product = $cartItem->product;
            if (!$product) {
                continue;
            }
            $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
            $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
        }

        $shipping_cost = $items->sum('shipping_cost');
        $discount = $items->sum('discount');
        $sum = ($subtotal + $tax + $shipping_cost) - $discount;

        return response()->json([
            'sub_total' => single_price($subtotal),
            'tax' => single_price($tax),
            'shipping_cost' => single_price($shipping_cost),
            'discount' => single_price($discount),
            'grand_total' => single_price($sum),
            'grand_total_value' => convert_price($sum),
            'coupon_code' => $items[0]->coupon_code,
            'coupon_applied' => $items[0]->coupon_applied == 1,
        ]);
    }

    public function count(Request $request)
    {
        $actor = $this->resolveCartActor($request);
        $user_id = $actor['user_id'];
        $temp_user_id = $actor['temp_user_id'];
        $count = ($user_id != null)
            ? Cart::where('user_id', $user_id)->count()
            : ($temp_user_id != null ? Cart::where('temp_user_id', $temp_user_id)->count() : 0);

        return response()->json([
            'count' => $count,
            'status' => true,
        ]);
    }

    public function getList(Request $request)
    {
        $actor = $this->resolveCartActor($request);
        $user_id = $actor['user_id'];
        $temp_user_id = $actor['temp_user_id'];

        $cartRelations = kirb_product_cart_relations('product.');
        $allCarts = ($user_id != null)
            ? Cart::with($cartRelations)->where('user_id', $user_id)->get()
            : ($temp_user_id != null ? Cart::with($cartRelations)->where('temp_user_id', $temp_user_id)->get() : collect());

        $currency_symbol = currency_symbol();
        $shops = [];
        $grand_total = 0.00;

        if ($allCarts->isNotEmpty()) {
            $groupedByOwner = $allCarts->groupBy('owner_id');
            $shopsByUserId = Shop::whereIn('user_id', $groupedByOwner->keys()->all())
                ->get()
                ->keyBy('user_id');

            foreach ($groupedByOwner as $owner_id => $ownerCarts) {
                $sub_total = 0.00;
                $shop_items_data = [];

                foreach ($ownerCarts as $cartItem) {
                    $product = $cartItem->product;
                    if (!$product) {
                        continue;
                    }
                    $rawItem = $cartItem->toArray();
                    $price = cart_product_price($rawItem, $product, false, false) * intval($rawItem["quantity"]);
                    $tax = cart_product_tax($rawItem, $product, false);
                    $stockRow = $product->stocks->where('variant', $rawItem['variation'])->first();

                    $shop_items_data_item = $rawItem;
                    $shop_items_data_item["id"] = intval($rawItem["id"]);
                    $shop_items_data_item["owner_id"] = intval($rawItem["owner_id"]);
                    $shop_items_data_item["user_id"] = intval($rawItem["user_id"]);
                    $shop_items_data_item["product_id"] = intval($rawItem["product_id"]);
                    $shop_items_data_item["product_name"] = $product->getTranslation('name');
                    $shop_items_data_item["auction_product"] = $product->auction_product;
                    $shop_items_data_item["product_thumbnail_image"] = uploaded_asset($product->thumbnail_img);
                    $shop_items_data_item["variation"] = $rawItem["variation"];
                    $shop_items_data_item["price"] = single_price($price);
                    $shop_items_data_item["currency_symbol"] = $currency_symbol;
                    $shop_items_data_item["tax"] = single_price($tax);
                    $shop_items_data_item["shipping_cost"] = (float) $rawItem["shipping_cost"];
                    $shop_items_data_item["quantity"] = intval($rawItem["quantity"]);
                    $shop_items_data_item["lower_limit"] = intval($product->min_qty);
                    $shop_items_data_item["upper_limit"] = intval(optional($stockRow)->qty ?? 0);

                    $sub_total += $price + $tax;
                    $shop_items_data[] = $shop_items_data_item;
                }

                $grand_total += $sub_total;
                $shop_data = $shopsByUserId->get($owner_id);
                $shops[] = [
                    'name' => $shop_data ? translate($shop_data->name) : translate("Inhouse"),
                    'owner_id' => (int) $owner_id,
                    'sub_total' => single_price($sub_total),
                    'cart_items' => $shop_items_data,
                ];
            }
        }

        return response()->json([
            "grand_total" => single_price($grand_total),
            "data" => $shops
        ]);
    }

    public function add(Request $request)
    {
        $actor = $this->resolveCartActor($request);
        $user_id = $actor['user_id'];
        $temp_user_id = $actor['temp_user_id'];
        if ($user_id == null && $temp_user_id == null) {
            $temp_user_id = bin2hex(random_bytes(10));
        }

        $auctionActive = addon_is_activated('auction');
        $check_auction_in_cart = false;
        $cartsCount = 0;
        if ($auctionActive) {
            $carts = ($user_id != null)
                ? Cart::with('product')->where('user_id', $user_id)->get()
                : Cart::with('product')->where('temp_user_id', $temp_user_id)->get();
            $check_auction_in_cart = CartUtility::check_auction_in_cart($carts);
            $cartsCount = count($carts);
        }

        $product = Product::with(kirb_product_cart_relations('', false))->findOrFail($request->id);
        if (!$product->canBeBought()) {
            return response()->json(['result' => false, 'temp_user_id' => $temp_user_id, 'message' => translate('This product is not available now.')], 200);
        }

        if ($check_auction_in_cart && $product->auction_product == 0) {
            return response()->json([
                'result' => false,
                'temp_user_id' => $temp_user_id,
                'message' => translate('Remove auction product from cart to add this product.')
            ], 200);
        }
        if ($auctionActive && $check_auction_in_cart == false && $cartsCount > 0 && $product->auction_product == 1) {
            return response()->json([
                'result' => false,
                'temp_user_id' => $temp_user_id,
                'message' => translate('Remove other products from cart to add this auction product.')
            ], 200);
        }

        if ($product->auction_product == 1
            && ($refusal = \App\Models\AuctionProductBid::purchaseRefusal($product, $user_id === null ? null : (int) $user_id, $request->quantity))) {
            return response()->json(['result' => false, 'temp_user_id' => $temp_user_id, 'message' => $refusal], 200);
        }

        if (!$this->isWholeNumberFrom($product, $request->quantity)) {
            return response()->json([
                'result' => false,
                'temp_user_id' => $temp_user_id,
                'message' => translate("Minimum") . " " . max(1, (int) $product->min_qty) . " " . translate("item(s) should be ordered")
            ], 200);
        }

        $variant = $request->variant;
        $tax = 0;
        $quantity = $request->quantity;

        $product_stock = $product->stocks->where('variant', $variant)->first();

        if($user_id != null) {
            $cart = Cart::firstOrNew([
                'variation' => $variant,
                'user_id' => $user_id,
                'product_id' => $request['id']
            ]);
        } else {
            $cart = Cart::firstOrNew([
                'variation' => $variant,
                'temp_user_id' => $temp_user_id,
                'product_id' => $request['id']
            ]);
        }


        $variant_string = $variant != null && $variant != "" ? translate("for") . " ($variant)" : "";

        if ($cart->exists && $product->digital == 0) {
            if ($product->auction_product == 1 && ($cart->product_id == $product->id)) {
                return response()->json([
                    'result' => false,
                    'message' => translate('This auction product is already added to your cart.')
                ], 200);
            }
            if ($product_stock->qty < $cart->quantity + $request['quantity']) {
                if ($product_stock->qty == 0) {
                    return response()->json([
                        'result' => false,
                        'temp_user_id' => $temp_user_id,
                        'message' => translate("Stock out")
                    ], 200);
                } else {
                    return response()->json([
                        'result' => false,
                        'temp_user_id' => $temp_user_id,
                        'message' => translate("Only") . " {$product_stock->qty} " . translate("item(s) are available") . " {$variant_string}"
                    ], 200);
                }
            }
            if ($product->digital == 1 && ($cart->product_id == $product->id)) {
                return response()->json([
                    'result' => false,
                    'temp_user_id' => $temp_user_id,
                    'message' => translate('Already added this product')
                ]);
            }
            $quantity = $cart->quantity + $request['quantity'];
        }

        $price = CartUtility::get_price($product, $product_stock, $request->quantity);
        $tax = CartUtility::tax_calculation($product, $price);
        CartUtility::save_cart_data($cart, $product, $price, $tax, $quantity);

        if (NagadUtility::create_balance_reference($request->cost_matrix) == false) {
            return response()->json(['result' => false, 'message' => 'Cost matrix error']);
        }

        return response()->json([
            'result' => true,
            'temp_user_id' => $temp_user_id,
            'message' => translate('Product added to cart successfully')
        ]);
    }

    /** A whole number, at least one, and not below what the product asks for. */
    private function isWholeNumberFrom(Product $product, $quantity): bool
    {
        return filter_var($quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => max(1, (int) $product->min_qty)]]) !== false;
    }

    public function changeQuantity(Request $request)
    {
        $actor = $this->resolveCartActor($request);
        $cartQuery = Cart::with(kirb_product_cart_relations('product.', false))->where('id', $request->id);
        if ($actor['user_id'] !== null) {
            $cartQuery->where('user_id', $actor['user_id']);
        } elseif ($actor['temp_user_id'] !== null) {
            $cartQuery->whereNull('user_id')->where('temp_user_id', $actor['temp_user_id']);
        } else {
            return response()->json(['result' => false, 'message' => translate('Unauthorized action.')], 403);
        }
        $cart = $cartQuery->first();
        if ($cart != null && $cart->product != null) {
            $product = $cart->product;
            if ($product->auction_product == 1) {
                return response()->json(['result' => false, 'message' => translate('Maximum available quantity reached')], 200);
            }
            if (!$this->isWholeNumberFrom($product, $request->quantity)) {
                return response()->json(['result' => false, 'message' => translate("Minimum") . " " . max(1, (int) $product->min_qty) . " " . translate("item(s) should be ordered")], 200);
            }
            $stockQty = optional($product->stocks->where('variant', $cart->variation)->first())->qty ?? 0;
            if ($stockQty >= $request->quantity) {
                $cart->update([
                    'quantity' => $request->quantity
                ]);

                return response()->json(['result' => true, 'message' => translate('Cart updated')], 200);
            } else {
                return response()->json(['result' => false, 'message' => translate('Maximum available quantity reached')], 200);
            }
        }

        return response()->json(['result' => false, 'message' => translate('Something went wrong')], 200);
    }

    public function process(Request $request)
    {
        $actor = $this->resolveCartActor($request);
        if ($actor['user_id'] === null && $actor['temp_user_id'] === null) {
            return response()->json(['result' => false, 'message' => translate('Unauthorized action.')], 403);
        }

        $cart_ids = array_values(array_filter(explode(",", (string) $request->cart_ids), fn ($id) => $id !== ''));
        $cart_quantities = explode(",", (string) $request->cart_quantities);

        if (!empty($cart_ids)) {
            $cartQuery = Cart::with(kirb_product_cart_relations('product.', false))->whereIn('id', $cart_ids);
            if ($actor['user_id'] !== null) {
                $cartQuery->where('user_id', $actor['user_id']);
            } else {
                $cartQuery->whereNull('user_id')->where('temp_user_id', $actor['temp_user_id']);
            }
            $cartsById = $cartQuery->get()->keyBy('id');

            $i = 0;
            foreach ($cart_ids as $cart_id) {
                $cart_item = $cartsById->get((int) $cart_id);
                if (!$cart_item || !$cart_item->product) {
                    return response()->json(['result' => false, 'message' => translate('Unauthorized action.')], 403);
                }
                $product = $cart_item->product;
                $requestedQty = (int) ($cart_quantities[$i] ?? 0);

                if ($product->auction_product == 1 && $requestedQty !== 1) {
                    return response()->json(['result' => false, 'message' => translate('An auction item can only be bought once.')], 200);
                }

                if (!$this->isWholeNumberFrom($product, $requestedQty)) {
                    return response()->json(['result' => false, 'message' => translate("Minimum") . " " . max(1, (int) $product->min_qty) . " " . translate("item(s) should be ordered for") . " {$product->name}"], 200);
                }

                $stock = optional($product->stocks->where('variant', $cart_item->variation)->first())->qty ?? 0;
                $variant_string = $cart_item->variation != null && $cart_item->variation != "" ? " ($cart_item->variation)" : "";
                if ($stock >= $requestedQty || $product->digital == 1) {
                    $cart_item->update([
                        'quantity' => $requestedQty
                    ]);
                } else {
                    if ($stock == 0) {
                        return response()->json(['result' => false, 'message' => translate("No item is available for") . " {$product->name}{$variant_string}," . translate("remove this from cart")], 200);
                    } else {
                        return response()->json(['result' => false, 'message' => translate("Only") . " {$stock} " . translate("item(s) are available for") . " {$product->name}{$variant_string}"], 200);
                    }
                }

                $i++;
            }

            return response()->json(['result' => true, 'message' => translate('Cart updated')], 200);
        } else {
            return response()->json(['result' => false, 'message' => translate('Cart is empty')], 200);
        }
    }

    public function destroy(Request $request, $id)
    {
        $actor = $this->resolveCartActor($request);
        $cartQuery = Cart::where('id', $id);
        if ($actor['user_id'] !== null) {
            $cartQuery->where('user_id', $actor['user_id']);
        } elseif ($actor['temp_user_id'] !== null) {
            $cartQuery->whereNull('user_id')->where('temp_user_id', $actor['temp_user_id']);
        } else {
            return response()->json(['result' => false, 'message' => translate('Unauthorized action.')], 403);
        }
        $cartQuery->delete();
        return response()->json(['result' => true, 'message' => translate('Product is successfully removed from your cart')], 200);
    }

    public function guestCustomerInfoCheck(Request $request){
        $user = addon_is_activated('otp_system') ? 
                User::where('email', $request->email)->orWhere('phone','+'.$request->phone)->first() :
                User::where('email', $request->email)->first();

        return response()->json([
            'result' => ($user != null) ? true : false
        ]);
    }
}
