<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\PickupPointResource;
use App\Models\Address;
use App\Models\Cart;
use App\Models\PickupPoint;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\Request;
class ShippingController extends Controller
{
    public function pickup_list()
    {
        $pickup_point_list = PickupPoint::where('pick_up_status', '=', 1)->get();

        return PickupPointResource::collection($pickup_point_list);
    }

    public function shipping_cost(Request $request)
    {
        $request->validate(['seller_list' => 'required|array', 'seller_list.*.seller_id' => 'required', 'seller_list.*.shipping_type' => 'required|string']);
        $actor         = $this->resolveCartActor($request);
        $userId        = $actor['user_id'];
        $tempUserId    = $actor['temp_user_id'];
        $cartRelations = kirb_product_cart_relations('product.', false);
        $main_carts    = ($userId != null)
            ? Cart::with($cartRelations)->where('user_id', $userId)->get()
            : ($tempUserId != null ? Cart::with($cartRelations)->where('temp_user_id', $tempUserId)->get() : collect());
        $cartsByOwner  = $main_carts->groupBy('owner_id');
        $mainIndexById = [];
        foreach ($main_carts as $idx => $item) {
            $mainIndexById[$item->id] = $idx;
        }

        $shipping_info = null;
        if ($userId != null && $main_carts->isNotEmpty()) {
            $address = Address::where('id', $main_carts->first()->address_id)->first();
            $shipping_info['country_id'] = optional($address)->country_id;
            $shipping_info['city_id'] = optional($address)->city_id;
        } elseif ($tempUserId != null) {
            $shipping_info['country_id'] = $request->country_id;
            $shipping_info['city_id'] = $request->city_id;
        }

        foreach ($request->seller_list as $seller) {
            $carts = $cartsByOwner->get($seller['seller_id'], collect())->values();

            foreach ($carts as $key => $cartItem) {
                $cartItem['shipping_cost'] = 0;

                if ($seller['shipping_type'] == 'pickup_point') {
                    $cartItem['shipping_type'] = 'pickup_point';
                    $cartItem['pickup_point'] = $seller['shipping_id'];
                } else if ($seller['shipping_type'] == 'home_delivery') {
                    $cartItem['shipping_type'] = 'home_delivery';
                    $cartItem['pickup_point'] = 0;

                    $mainIdx = $mainIndexById[$cartItem->id] ?? $key;
                    $cartItem['shipping_cost'] = getShippingCost($main_carts, $mainIdx, $shipping_info);
                } else if ($seller['shipping_type'] == 'carrier') {
                    $cartItem['shipping_type'] = 'carrier';
                    $cartItem['pickup_point'] = 0;
                    $cartItem['carrier_id'] = $seller['shipping_id'];
                    $cartItem['shipping_cost'] = getShippingCost($carts, $key, $shipping_info, $seller['shipping_id']);
                }

                $cartItem->save();
            }
        }

        //Total shipping cost $calculate_shipping
        $total_shipping_cost = $main_carts->sum('shipping_cost');
        return response()->json(['result' => true, 'shipping_type' => get_setting('shipping_type'), 'value' => convert_price($total_shipping_cost), 'value_string' => format_price(convert_price($total_shipping_cost))], 200);
    }


    public function getDeliveryInfo(Request $request)
    {
        $actor         = $this->resolveCartActor($request);
        $userId        = $actor['user_id'];
        $tempUserId    = $actor['temp_user_id'];
        $cartRelations = kirb_product_cart_relations('product.');
        $allCarts      = ($userId != null)
            ? Cart::with($cartRelations)->where('user_id', $userId)->get()
            : ($tempUserId != null ? Cart::with($cartRelations)->where('temp_user_id', $tempUserId)->get() : collect());

        $shipping_info = [];
        if ($userId != null && $allCarts->isNotEmpty()) {
            $address = Address::where('id', $allCarts->first()->address_id)->first();
            $shipping_info['country_id'] = optional($address)->country_id;
            $shipping_info['city_id'] = optional($address)->city_id;
        } elseif ($tempUserId != null) {
            $shipping_info['country_id'] = $request->country_id;
            $shipping_info['city_id'] = $request->city_id;
        }

        $shops = [];
        if ($allCarts->isNotEmpty()) {
            $groupedByOwner = $allCarts->groupBy('owner_id');
            $shopsByUserId = Shop::whereIn('user_id', $groupedByOwner->keys()->all())
                ->get()
                ->keyBy('user_id');
            $pickupPointList = get_setting('pickup_point') == 1
                ? PickupPointResource::collection(PickupPoint::where('pick_up_status', '=', 1)->get())
                : [];

            foreach ($groupedByOwner as $owner_id => $ownerCarts) {
                $shop_items_data = [];
                foreach ($ownerCarts as $cartItem) {
                    $product = $cartItem->product;
                    if (!$product) {
                        continue;
                    }
                    $rawItem = $cartItem->toArray();
                    $rawItem["id"] = intval($rawItem["id"]);
                    $rawItem["owner_id"] = intval($rawItem["owner_id"]);
                    $rawItem["user_id"] = intval($rawItem["user_id"]);
                    $rawItem["temp_user_id"] = intval($rawItem["temp_user_id"]);
                    $rawItem["product_id"] = intval($rawItem["product_id"]);
                    $rawItem["product_name"] = $product->getTranslation('name');
                    $rawItem["product_thumbnail_image"] = uploaded_asset($product->thumbnail_img);
                    $rawItem["product_is_digital"] = $product->digital == 1;
                    $shop_items_data[] = $rawItem;
                }

                $shop_data = $shopsByUserId->get($owner_id);
                $shops[] = [
                    'name' => $shop_data ? $shop_data->name : "Inhouse",
                    'owner_id' => (int) $owner_id,
                    'cart_items' => $shop_items_data,
                    'carriers' => seller_base_carrier_list($owner_id, $userId, $tempUserId, $shipping_info, $allCarts),
                    'pickup_points' => $pickupPointList,
                ];
            }
        }
        return response()->json($shops);
    }
}
