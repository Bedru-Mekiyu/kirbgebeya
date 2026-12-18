<?php

use Carbon\Carbon;
use App\Models\Tax;
use App\Models\Cart;
use App\Models\City;
use App\Models\Shop;
use App\Models\User;
use App\Models\Addon;
use App\Models\Brand;
use App\Models\Color;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use App\Models\Coupon;
use App\Models\Seller;
use App\Models\Upload;
use App\Models\Wallet;
use App\Models\Address;
use App\Models\Carrier;
use App\Models\Country;
use App\Models\Product;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Language;
use App\Models\Wishlist;
use App\Models\Attribute;
use App\Models\ClubPoint;
use App\Models\FlashDeal;
use App\Models\CouponUsage;
use App\Models\DeliveryBoy;
use App\Models\OrderDetail;
use App\Models\PickupPoint;
use App\Models\Translation;
use App\Models\BlogCategory;
use App\Models\Conversation;
use App\Models\FollowSeller;
use App\Models\ProductStock;
use App\Models\CombinedOrder;
use App\Models\SellerPackage;
use App\Models\AffiliateConfig;
use App\Models\AffiliateOption;
use App\Models\BusinessSetting;
use App\Models\CustomerPackage;
use App\Models\CustomerProduct;
use App\Utility\SendSMSUtility;
use App\Utility\CategoryUtility;
use App\Models\AuctionProductBid;
use App\Models\ManualPaymentMethod;
use App\Models\SellerPackagePayment;
use App\Utility\NotificationUtility;
use App\Http\Resources\V2\CarrierCollection;
use App\Http\Controllers\AffiliateController;
use App\Http\Controllers\ClubPointController;
use App\Http\Controllers\CommissionController;
use AizPackages\ColorCodeConverter\Services\ColorCodeConverter;
use App\Models\FlashDealProduct;
use App\Models\LastViewedProduct;
use App\Models\UserCoupon;

//sensSMS function for OTP
if (!function_exists('sendSMS')) {
    function sendSMS($to, $from, $text, $template_id)
    {
        return SendSMSUtility::sendSMS($to, $from, $text, $template_id);
    }
}

//highlights the selected navigation on admin panel
if (!function_exists('areActiveRoutes')) {
    function areActiveRoutes(array $routes, $output = "active")
    {
        foreach ($routes as $route) {
            if (Route::currentRouteName() == $route && (url()->current() != url('/admin/website/custom-pages/edit/home'))) return $output;
        }
    }
}

//highlights the selected navigation on frontend
if (!function_exists('areActiveRoutesHome')) {
    function areActiveRoutesHome(array $routes, $output = "active")
    {
        foreach ($routes as $route) {
            if (Route::currentRouteName() == $route) return $output;
        }
    }
}

//highlights the selected navigation on frontend
if (!function_exists('default_language')) {
    function default_language()
    {
        return config('app.default_language', 'en');
    }
}

/**
 * Save JSON File
 * @return Response
 */
if (!function_exists('convert_to_usd')) {
    function convert_to_usd($amount)
    {
        $currency = Currency::find(get_setting('system_default_currency'));
        return (floatval($amount) / floatval($currency->exchange_rate)) * Currency::where('code', 'USD')->first()->exchange_rate;
    }
}

if (!function_exists('convert_to_kes')) {
    function convert_to_kes($amount)
    {
        $currency = Currency::find(get_setting('system_default_currency'));
        return (floatval($amount) / floatval($currency->exchange_rate)) * Currency::where('code', 'KES')->first()->exchange_rate;
    }
}

// get all active countries
if (!function_exists('get_active_countries')) {
    function get_active_countries()
    {
        return Cache::remember('active_countries_v1', 300, function () {
            return Country::query()->isEnabled()->get();
        });
    }
}

//filter products based on vendor activation system
if (!function_exists('filter_products')) {
    function filter_products($products)
    {

        $products = $products->isApprovedPublished()->where('auction_product', 0);

        if (!addon_is_activated('wholesale')) {
            $products = $products->where('wholesale_product', 0);
        }
        $verified_sellers = verified_sellers_id();
        if (get_setting('vendor_system_activation') == 1) {
            return $products->where(function ($p) use ($verified_sellers) {
                $p->where('added_by', 'admin')->orWhere(function ($q) use ($verified_sellers) {
                    $q->whereIn('user_id', $verified_sellers);
                });
            });
        } else {
            return $products->where('added_by', 'admin');
        }
    }
}

//cache products based on category
if (!function_exists('get_cached_products')) {
    function get_cached_products($category_id = null, $limit = 5)
    {
        // A pool larger than one row, so the home page can skip products it already shows.
        return Cache::remember('products-category-' . $category_id, 86400, function () use ($category_id) {
            return filter_products(
                Product::query()
                    ->with(['thumbnail', 'taxes', 'stocks', 'product_translations'])
                    ->where('category_id', $category_id)
            )->latest()->take(30)->get();
        })->take($limit);
    }
}

if (!function_exists('verified_sellers_id')) {
    function verified_sellers_id()
    {
        return Cache::rememberForever('verified_sellers_id', function () {
            return Shop::where('verification_status', 1)
                ->whereHas('user', fn ($user) => $user->where('banned', 0))
                ->pluck('user_id')->toArray();
        });
    }
}

// if (!function_exists('unbanned_sellers_id')) {
//     function unbanned_sellers_id()
//     {
//         return Cache::rememberForever('unbanned_sellers_id', function () {
//             return App\Models\User::where('user_type', 'seller')->where('banned', 0)->pluck('id')->toArray();
//         });
//     }
// }

if (!function_exists('get_system_default_currency')) {
    function get_system_default_currency()
    {
        if (!app()->bound('kirb_default_currency')) {
            app()->scoped('kirb_default_currency', function () {
                return Cache::remember('system_default_currency', 86400, function () {
                    return Currency::findOrFail(get_setting('system_default_currency'));
                });
            });
        }
        return app('kirb_default_currency');
    }
}

//converts currency to home default currency
if (!function_exists('convert_price')) {
    function convert_price($price)
    {
        $defaultCurrency = get_system_default_currency();
        $sessionCurrency = Session::get('currency_code');
        if ($sessionCurrency !== null && $sessionCurrency != $defaultCurrency->code) {
            $price = floatval($price) / floatval($defaultCurrency->exchange_rate);
            $price = floatval($price) * floatval(Session::get('currency_exchange_rate'));
        }

        $headerCurrency = request()->header('Currency-Code');
        if ($headerCurrency && $headerCurrency != $defaultCurrency->code) {
            $currencies = Cache::remember('active_currencies_by_code_v1', 300, function () {
                return Currency::where('status', 1)->pluck('exchange_rate', 'code')->toArray();
            });
            if (isset($currencies[$headerCurrency]) && (float) $defaultCurrency->exchange_rate > 0) {
                $price = floatval($price) / floatval($defaultCurrency->exchange_rate);
                $price = floatval($price) * floatval($currencies[$headerCurrency]);
            }
        }
        return $price;
    }
}

// Normalizes legacy currency codes (e.g. "Rupee") to standard ISO 4217 codes.
if (!function_exists('currency_iso_code')) {
    function currency_iso_code(?string $code): string
    {
        $normalized = strtoupper(trim((string) $code));
        if ($normalized === '') {
            return '';
        }

        $aliases = [
            'RUPEE' => 'INR',
        ];

        return $aliases[$normalized] ?? $normalized;
    }
}

//gets currency symbol (displayed as ISO code on storefront and API)
if (!function_exists('currency_symbol')) {
    function currency_symbol()
    {
        if (Session::has('currency_code')) {
            return currency_iso_code(Session::get('currency_code'));
        }
        if (request()->header('Currency-Code')) {
            return currency_iso_code(request()->header('Currency-Code'));
        }
        if (Session::has('currency_symbol')) {
            return currency_iso_code(Session::get('currency_symbol'));
        }
        return currency_iso_code(get_system_default_currency()->code);
    }
}

//formats currency
if (!function_exists('format_price')) {
    function format_price($price, $isMinimize = false)
    {
        $decimals = (int) get_setting('no_of_decimals');
        if (get_setting('decimal_separator') == 1) {
            $fomated_price = number_format($price, $decimals);
        } else {
            $fomated_price = number_format($price, $decimals, ',', '.');
        }

        // Minimize the price 
        if ($isMinimize) {
            $temp = number_format($price / 1000000000, $decimals, ".", "");

            if ($temp >= 1) {
                $fomated_price = $temp . "B";
            } else {
                $temp = number_format($price / 1000000, $decimals, ".", "");
                if ($temp >= 1) {
                    $fomated_price = $temp . "M";
                }
            }
        }

        $symbol = currency_symbol();
        $symbolFormat = get_setting('symbol_format');
        if ($symbolFormat == 1 || $symbolFormat == 3) {
            $separator = ($symbolFormat == 3 || preg_match('/[A-Za-z]$/', $symbol)) ? ' ' : '';
            return $symbol . $separator . $fomated_price;
        }
        $separator = ($symbolFormat == 4 || preg_match('/^[A-Za-z]/', $symbol)) ? ' ' : '';
        return $fomated_price . $separator . $symbol;
    }
}

//formats price to home default price with convertion
if (!function_exists('single_price')) {
    function single_price($price)
    {
        return format_price(convert_price($price));
    }
}

if (!function_exists('discount_in_percentage')) {
    function discount_in_percentage($product)
    {
        $base = home_base_price($product, false);
        $reduced = home_discounted_base_price($product, false);
        $discount = $base - $reduced;
        $dp = ($discount * 100) / ($base > 0 ? $base : 1);
        return round($dp);
    }
}

//Shows Price on page based on carts
if (!function_exists('cart_product_price')) {
    function cart_product_price($cart_product, $product, $formatted = true, $tax = true)
    {
        if ($product->auction_product == 0) {
            $str = '';
            if ($cart_product['variation'] != null) {
                $str = $cart_product['variation'];
            }
            $price = 0;
            $product_stock = $product->stocks->where('variant', $str)->first();
            if ($product_stock) {
                $price = $product_stock->price;
            }

            if ($product->wholesale_product) {
                $wholesalePrice = $product_stock->wholesalePrices->where('min_qty', '<=', $cart_product['quantity'])->where('max_qty', '>=', $cart_product['quantity'])->first();
                if ($wholesalePrice) {
                    $price = $wholesalePrice->price;
                }
            }

            //discount calculation
            $discount_applicable = false;

            if ($product->discount_start_date == null) {
                $discount_applicable = true;
            } elseif (
                strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
                strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
            ) {
                $discount_applicable = true;
            }

            if ($discount_applicable) {
                if ($product->discount_type == 'percent') {
                    $price -= ($price * $product->discount) / 100;
                } elseif ($product->discount_type == 'amount') {
                    $price -= $product->discount;
                }
            }
        } else {
            $price = $product->bids->max('amount');
        }

        //calculation of taxes 
        if ($tax) {
            $taxAmount = 0;
            foreach ($product->taxes as $product_tax) {
                if ($product_tax->tax_type == 'percent') {
                    $taxAmount += ($price * $product_tax->tax) / 100;
                } elseif ($product_tax->tax_type == 'amount') {
                    $taxAmount += $product_tax->tax;
                }
            }
            $price += $taxAmount;
        }

        if ($formatted) {
            return format_price(convert_price($price));
        } else {
            return $price;
        }
    }
}

if (!function_exists('cart_product_tax')) {
    function cart_product_tax($cart_product, $product, $formatted = true)
    {
        $str = '';
        if ($cart_product['variation'] != null) {
            $str = $cart_product['variation'];
        }
        $product_stock = $product->stocks->where('variant', $str)->first();
        $price = $product_stock->price;

        //discount calculation
        $discount_applicable = false;

        if ($product->discount_start_date == null) {
            $discount_applicable = true;
        } elseif (
            strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
            strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
        ) {
            $discount_applicable = true;
        }

        if ($discount_applicable) {
            if ($product->discount_type == 'percent') {
                $price -= ($price * $product->discount) / 100;
            } elseif ($product->discount_type == 'amount') {
                $price -= $product->discount;
            }
        }

        //calculation of taxes 
        $tax = 0;
        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $tax += ($price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $tax += $product_tax->tax;
            }
        }

        if ($formatted) {
            return format_price(convert_price($tax));
        } else {
            return $tax;
        }
    }
}

if (!function_exists('cart_product_discount')) {
    function cart_product_discount($cart_product, $product, $formatted = false)
    {
        $str = '';
        if ($cart_product['variation'] != null) {
            $str = $cart_product['variation'];
        }
        $product_stock = $product->stocks->where('variant', $str)->first();
        $price = $product_stock->price;

        //discount calculation
        $discount_applicable = false;
        $discount = 0;

        if ($product->discount_start_date == null) {
            $discount_applicable = true;
        } elseif (
            strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
            strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
        ) {
            $discount_applicable = true;
        }

        if ($discount_applicable) {
            if ($product->discount_type == 'percent') {
                $discount = ($price * $product->discount) / 100;
            } elseif ($product->discount_type == 'amount') {
                $discount = $product->discount;
            }
        }

        if ($formatted) {
            return format_price(convert_price($discount));
        } else {
            return $discount;
        }
    }
}

// all discount
if (!function_exists('carts_product_discount')) {
    function carts_product_discount($cart_products, $formatted = false)
    {
        $discount = 0;
        foreach ($cart_products as $key => $cart_product) {
            $str = '';
            $product = \App\Models\Product::find($cart_product['product_id']);
            if ($cart_product['variation'] != null) {
                $str = $cart_product['variation'];
            }
            $product_stock = $product->stocks->where('variant', $str)->first();
            $price = $product_stock->price;

            //discount calculation
            $discount_applicable = false;

            if ($product->discount_start_date == null) {
                $discount_applicable = true;
            } elseif (
                strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
                strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
            ) {
                $discount_applicable = true;
            }

            if ($discount_applicable) {
                if ($product->discount_type == 'percent') {
                    $discount += ($price * $product->discount) / 100;
                } elseif ($product->discount_type == 'amount') {
                    $discount += $product->discount;
                }
            }
        }

        if ($formatted) {
            return format_price(convert_price($discount));
        } else {
            return $discount;
        }
    }
}

// carts coupon discount
if (!function_exists('carts_coupon_discount')) {
    function carts_coupon_discount($code, $formatted = false)
    {
        $coupon = Coupon::where('code', $code)->first();
        $coupon_discount = 0;
        if ($coupon != null) {
            if (strtotime(date('d-m-Y')) >= $coupon->start_date && strtotime(date('d-m-Y')) <= $coupon->end_date) {
                if (CouponUsage::where('user_id', Auth::user()->id)->where('coupon_id', $coupon->id)->first() == null) {
                    $coupon_details = json_decode($coupon->details);
                    $carts = Cart::where('user_id', Auth::user()->id)
                        ->where('owner_id', $coupon->user_id)
                        ->get();
                    if ($coupon->type == 'cart_base') {
                        $subtotal = 0;
                        $tax = 0;
                        $shipping = 0;
                        foreach ($carts as $key => $cartItem) {
                            $product = Product::find($cartItem['product_id']);
                            $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                            $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                            $shipping += $cartItem['shipping_cost'];
                        }
                        $sum = $subtotal + $tax + $shipping;
                        if ($sum >= $coupon_details->min_buy) {
                            if ($coupon->discount_type == 'percent') {
                                $coupon_discount = ($sum * $coupon->discount) / 100;
                                if ($coupon_discount > $coupon_details->max_discount) {
                                    $coupon_discount = $coupon_details->max_discount;
                                }
                            } elseif ($coupon->discount_type == 'amount') {
                                $coupon_discount = $coupon->discount;
                            }
                        }
                    } elseif ($coupon->type == 'product_base') {
                        foreach ($carts as $key => $cartItem) {
                            $product = Product::find($cartItem['product_id']);
                            foreach ($coupon_details as $key => $coupon_detail) {
                                if ($coupon_detail->product_id == $cartItem['product_id']) {
                                    if ($coupon->discount_type == 'percent') {
                                        $coupon_discount += (cart_product_price($cartItem, $product, false, false) * $coupon->discount / 100) * $cartItem['quantity'];
                                    } elseif ($coupon->discount_type == 'amount') {
                                        $coupon_discount += $coupon->discount * $cartItem['quantity'];
                                    }
                                }
                            }
                        }
                    }
                }
            }
            if ($coupon_discount > 0) {
                Cart::where('user_id', Auth::user()->id)
                    ->where('owner_id', $coupon->user_id)
                    ->update(
                        [
                            'discount' => $coupon_discount / count($carts),
                        ]
                    );
            } else {
                Cart::where('user_id', Auth::user()->id)
                    ->where('owner_id', $coupon->user_id)
                    ->update(
                        [
                            'discount' => 0,
                            'coupon_code' => null,
                        ]
                    );
            }
        }
        if ($formatted) {
            return format_price(convert_price($coupon_discount));
        } else {
            return $coupon_discount;
        }
    }
}


//Shows Price on page based on low to high
if (!function_exists('home_price')) {
    function home_price($product, $formatted = true)
    {
        $lowest_price = $product->unit_price;
        $highest_price = $product->unit_price;

        if ($product->variant_product) {
            foreach ($product->stocks as $key => $stock) {
                if ($lowest_price > $stock->price) {
                    $lowest_price = $stock->price;
                }
                if ($highest_price < $stock->price) {
                    $highest_price = $stock->price;
                }
            }
        }

        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $lowest_price += ($lowest_price * $product_tax->tax) / 100;
                $highest_price += ($highest_price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $lowest_price += $product_tax->tax;
                $highest_price += $product_tax->tax;
            }
        }

        if ($formatted) {
            if ($lowest_price == $highest_price) {
                return format_price(convert_price($lowest_price));
            } else {
                return format_price(convert_price($lowest_price)) . ' - ' . format_price(convert_price($highest_price));
            }
        } else {
            return $lowest_price . ' - ' . $highest_price;
        }
    }
}

//Shows Price on page based on low to high with discount
if (!function_exists('home_discounted_price')) {
    function home_discounted_price($product, $formatted = true)
    {
        $lowest_price = $product->unit_price;
        $highest_price = $product->unit_price;

        if ($product->variant_product) {
            foreach ($product->stocks as $key => $stock) {
                if ($lowest_price > $stock->price) {
                    $lowest_price = $stock->price;
                }
                if ($highest_price < $stock->price) {
                    $highest_price = $stock->price;
                }
            }
        }

        $discount_applicable = false;

        if ($product->discount_start_date == null) {
            $discount_applicable = true;
        } elseif (
            strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
            strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
        ) {
            $discount_applicable = true;
        }

        if ($discount_applicable) {
            if ($product->discount_type == 'percent') {
                $lowest_price -= ($lowest_price * $product->discount) / 100;
                $highest_price -= ($highest_price * $product->discount) / 100;
            } elseif ($product->discount_type == 'amount') {
                $lowest_price -= $product->discount;
                $highest_price -= $product->discount;
            }
        }

        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $lowest_price += ($lowest_price * $product_tax->tax) / 100;
                $highest_price += ($highest_price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $lowest_price += $product_tax->tax;
                $highest_price += $product_tax->tax;
            }
        }

        if ($formatted) {
            if ($lowest_price == $highest_price) {
                return format_price(convert_price($lowest_price));
            } else {
                return format_price(convert_price($lowest_price)) . ' - ' . format_price(convert_price($highest_price));
            }
        } else {
            return $lowest_price . ' - ' . $highest_price;
        }
    }
}

//Shows Base Price
if (!function_exists('home_base_price_by_stock_id')) {
    function home_base_price_by_stock_id($id)
    {
        $product_stock = ProductStock::findOrFail($id);
        $price = $product_stock->price;
        $tax = 0;

        foreach ($product_stock->product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $tax += ($price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $tax += $product_tax->tax;
            }
        }
        $price += $tax;
        return format_price(convert_price($price));
    }
}


if (!function_exists('home_base_price')) {
    function home_base_price($product, $formatted = true)
    {
        $price = $product->unit_price;
        $tax = 0;

        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $tax += ($price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $tax += $product_tax->tax;
            }
        }
        $price += $tax;
        return $formatted ? format_price(convert_price($price)) : convert_price($price);
    }
}

//Shows Base Price with discount
if (!function_exists('home_discounted_base_price_by_stock_id')) {
    function home_discounted_base_price_by_stock_id($id)
    {
        $product_stock = ProductStock::findOrFail($id);
        $product = $product_stock->product;
        $price = $product_stock->price;
        $tax = 0;

        $discount_applicable = false;

        if ($product->discount_start_date == null) {
            $discount_applicable = true;
        } elseif (
            strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
            strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
        ) {
            $discount_applicable = true;
        }

        if ($discount_applicable) {
            if ($product->discount_type == 'percent') {
                $price -= ($price * $product->discount) / 100;
            } elseif ($product->discount_type == 'amount') {
                $price -= $product->discount;
            }
        }

        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $tax += ($price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $tax += $product_tax->tax;
            }
        }
        $price += $tax;

        return format_price(convert_price($price));
    }
}


//Shows Base Price with discount
if (!function_exists('home_discounted_base_price')) {
    function home_discounted_base_price($product, $formatted = true)
    {
        $price = $product->unit_price;
        $tax = 0;

        $discount_applicable = false;

        if ($product->discount_start_date == null) {
            $discount_applicable = true;
        } elseif (
            strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
            strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
        ) {
            $discount_applicable = true;
        }

        if ($discount_applicable) {
            if ($product->discount_type == 'percent') {
                $price -= ($price * $product->discount) / 100;
            } elseif ($product->discount_type == 'amount') {
                $price -= $product->discount;
            }
        }

        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $tax += ($price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $tax += $product_tax->tax;
            }
        }
        $price += $tax;


        return $formatted ? format_price(convert_price($price)) : convert_price($price);
    }
}

if (!function_exists('renderStarRating')) {
    function renderStarRating($rating, $maxRating = 5)
    {
        $fullStar = "<i class = 'las la-star active'></i>";
        $halfStar = "<i class = 'las la-star half'></i>";
        $emptyStar = "<i class = 'las la-star'></i>";
        $rating = $rating <= $maxRating ? $rating : $maxRating;

        $fullStarCount = (int)$rating;
        $halfStarCount = ceil($rating) - $fullStarCount;
        $emptyStarCount = $maxRating - $fullStarCount - $halfStarCount;

        $html = str_repeat($fullStar, $fullStarCount);
        $html .= str_repeat($halfStar, $halfStarCount);
        $html .= str_repeat($emptyStar, $emptyStarCount);
        echo $html;
    }
}

function translate($key, $lang = null, $addslashes = false)
{
    if ($lang == null) {
        $lang = App::getLocale();
    }

    $lang_key = preg_replace('/[^A-Za-z0-9\_]/', '', str_replace(' ', '_', strtolower($key)));

    if (!app()->bound('kirb_translations_cache')) {
        app()->scoped('kirb_translations_cache', function () {
            return new \ArrayObject();
        });
    }
    $cached_translations = app('kirb_translations_cache');
    if (!isset($cached_translations['en'])) {
        $cached_translations['en'] = Cache::rememberForever('translations-en', function () {
            return Translation::where('lang', 'en')->pluck('lang_value', 'lang_key')->toArray();
        });
    }

    if (!isset($cached_translations['en'][$lang_key])) {
        $val = str_replace(array("\r", "\n", "\r\n"), "", $key);
        $enMap = $cached_translations['en'];
        $enMap[$lang_key] = $val;
        $cached_translations['en'] = $enMap;
        if ($lang_key !== '') {
            try {
                Translation::firstOrCreate(
                    ['lang' => 'en', 'lang_key' => $lang_key],
                    ['lang_value' => $val]
                );
            } catch (\Throwable $e) {}
            Cache::forever('translations-en', $enMap);
        }
    }

    $translations_en = $cached_translations['en'];

    // return user session lang
    if (!isset($cached_translations[$lang])) {
        $cached_translations[$lang] = Cache::rememberForever("translations-{$lang}", function () use ($lang) {
            return Translation::where('lang', $lang)->pluck('lang_value', 'lang_key')->toArray();
        });
    }
    $translation_locale = $cached_translations[$lang];

    if (isset($translation_locale[$lang_key])) {
        return $addslashes ? addslashes(trim($translation_locale[$lang_key])) : trim($translation_locale[$lang_key]);
    }

    // return default lang if session lang not found
    $default_lang = config('app.default_language', 'en');
    if (!isset($cached_translations[$default_lang])) {
        $cached_translations[$default_lang] = Cache::rememberForever("translations-{$default_lang}", function () use ($default_lang) {
            return Translation::where('lang', $default_lang)->pluck('lang_value', 'lang_key')->toArray();
        });
    }
    $translations_default = $cached_translations[$default_lang];

    if (isset($translations_default[$lang_key])) {
        return $addslashes ? addslashes(trim($translations_default[$lang_key])) : trim($translations_default[$lang_key]);
    }

    // fallback to en lang
    if (!isset($translations_en[$lang_key])) {
        return trim($key);
    }
    return $addslashes ? addslashes(trim($translations_en[$lang_key])) : trim($translations_en[$lang_key]);
}

function remove_invalid_charcaters($str)
{
    $str = str_ireplace(array("\\"), '', $str);
    return str_ireplace(array('"'), '\"', $str);
}

if (!function_exists('translation_tables')) {
    function translation_tables($uniqueIdentifier)
    {
        $noTableAddons =  ['african_pg', 'paytm', 'pos_system'];
        if (!in_array($uniqueIdentifier, $noTableAddons)) {
            $addons = [];
            $addons['affiliate'] = ['affiliate_options', 'affiliate_configs', 'affiliate_users', 'affiliate_payments', 'affiliate_withdraw_requests', 'affiliate_logs', 'affiliate_stats'];
            $addons['auction'] = ['auction_product_bids'];
            $addons['club_point'] = ['club_points', 'club_point_details'];
            $addons['delivery_boy'] = ['delivery_boys', 'delivery_histories', 'delivery_boy_payments', 'delivery_boy_collections'];
            $addons['offline_payment'] = ['manual_payment_methods'];
            $addons['otp_system'] = ['otp_configurations', 'sms_templates'];
            $addons['refund_request'] = ['refund_requests'];
            $addons['seller_subscription'] = ['seller_packages', 'seller_package_translations', 'seller_package_payments'];
            $addons['wholesale'] = ['wholesale_prices'];

            foreach ($addons as $key => $addon_tables) {
                if ($key == $uniqueIdentifier) {
                    foreach ($addon_tables as $table) {
                        Schema::dropIfExists($table);
                    }
                }
            }
        }
    }
}

function getShippingCost($carts, $index, $shipping_info = '', $carrier = '')
{
    $shipping_type = get_setting('shipping_type');
    $cartItem = $carts[$index] ?? null;
    if (!$cartItem) {
        return 0;
    }

    // Batch-resolve products once for the whole cart collection to eliminate O(N^2) Product::find() queries.
    $productIds = [];
    $missingProductIds = [];
    $productsById = [];
    foreach ($carts as $item) {
        $pid = (int) $item['product_id'];
        $productIds[$pid] = $pid;
        if (is_object($item) && method_exists($item, 'relationLoaded') && $item->relationLoaded('product') && $item->product) {
            $productsById[$pid] = $item->product;
        } elseif (!isset($productsById[$pid])) {
            $cached = get_single_product($pid);
            if ($cached) {
                $productsById[$pid] = $cached;
            } else {
                $missingProductIds[$pid] = $pid;
            }
        }
    }
    if (!empty($missingProductIds)) {
        $loadedProducts = Product::with(kirb_product_cart_relations('', false))
            ->whereIn('id', array_values($missingProductIds))
            ->get()
            ->keyBy('id');
        foreach ($loadedProducts as $pid => $loadedProduct) {
            $productsById[$pid] = $loadedProduct;
            app()->instance('kirb_single_product_' . $pid, $loadedProduct);
        }
    }

    $product = $productsById[(int) $cartItem['product_id']] ?? null;
    if (!$product || $product->digital == 1) {
        return 0;
    }

    $admin_products = array();
    $seller_products = array();
    $admin_product_total_weight = 0;
    $admin_product_total_price = 0;
    $seller_product_total_weight = array();
    $seller_product_total_price = array();

    foreach ($carts as $cart_item) {
        $item_product = $productsById[(int) $cart_item['product_id']] ?? null;
        if (!$item_product) {
            continue;
        }
        if ($item_product->added_by == 'admin') {
            $admin_products[] = $cart_item['product_id'];

            if ($shipping_type == 'carrier_wise_shipping') {
                $admin_product_total_weight += ($item_product->weight * $cart_item['quantity']);
                $admin_product_total_price += (cart_product_price($cart_item, $item_product, false, false) * $cart_item['quantity']);
            }
        } else {
            $sellerId = $item_product->user_id;
            if (!isset($seller_products[$sellerId])) {
                $seller_products[$sellerId] = [];
                $seller_product_total_weight[$sellerId] = 0;
                $seller_product_total_price[$sellerId] = 0;
            }
            $seller_products[$sellerId][] = $cart_item['product_id'];

            if ($shipping_type == 'carrier_wise_shipping') {
                $seller_product_total_weight[$sellerId] += ($item_product->weight * $cart_item['quantity']);
                $seller_product_total_price[$sellerId] += (cart_product_price($cart_item, $item_product, false, false) * $cart_item['quantity']);
            }
        }
    }

    if ($shipping_type == 'flat_rate') {
        $count = count($carts);
        return $count > 0 ? get_setting('flat_rate_shipping_cost') / $count : 0;
    } elseif ($shipping_type == 'seller_wise_shipping') {
        if ($product->added_by == 'admin') {
            $count = count($admin_products);
            return $count > 0 ? get_setting('shipping_cost_admin') / $count : 0;
        } else {
            $sellerId = $product->user_id;
            $shopKey = 'kirb_shop_user_' . $sellerId;
            if (!app()->bound($shopKey)) {
                app()->instance($shopKey, Shop::where('user_id', $sellerId)->first());
            }
            $shop = app($shopKey);
            $count = isset($seller_products[$sellerId]) ? count($seller_products[$sellerId]) : 1;
            return ($shop ? $shop->shipping_cost : 0) / max(1, $count);
        }
    } elseif ($shipping_type == 'area_wise_shipping') {
        $cityId = $shipping_info['city_id'] ?? null;
        $city = null;
        if ($cityId !== null) {
            $cityKey = 'kirb_city_' . $cityId;
            if (!app()->bound($cityKey)) {
                app()->instance($cityKey, City::where('id', $cityId)->first());
            }
            $city = app($cityKey);
        }

        if ($city != null) {
            if ($product->added_by == 'admin') {
                return $city->cost / max(1, count($admin_products));
            } else {
                $sellerCount = isset($seller_products[$product->user_id]) ? count($seller_products[$product->user_id]) : 1;
                return $city->cost / max(1, $sellerCount);
            }
        }
        return 0;
    } elseif ($shipping_type == 'carrier_wise_shipping') {
        $countryId = $shipping_info['country_id'] ?? null;
        $user_zone = 0;
        if ($countryId !== null) {
            $countryKey = 'kirb_country_' . $countryId;
            if (!app()->bound($countryKey)) {
                app()->instance($countryKey, Country::where('id', $countryId)->first());
            }
            $country = app($countryKey);
            $user_zone = $country ? (int) $country->zone_id : 0;
        }

        if ($carrier == null || $user_zone == 0) {
            return 0;
        }

        $carrierKey = 'kirb_carrier_with_ranges_' . $carrier;
        if (!app()->bound($carrierKey)) {
            app()->instance($carrierKey, Carrier::with('carrier_ranges.carrier_range_prices')->find($carrier));
        }
        $carrierModel = app($carrierKey);
        if (!$carrierModel || !$carrierModel->carrier_ranges->first()) {
            return 0;
        }

        $carrier_billing_type = $carrierModel->carrier_ranges->first()->billing_type;
        if ($product->added_by == 'admin') {
            $itemsWeightOrPrice = $carrier_billing_type == 'weight_based' ? $admin_product_total_weight : $admin_product_total_price;
        } else {
            $itemsWeightOrPrice = $carrier_billing_type == 'weight_based'
                ? ($seller_product_total_weight[$product->user_id] ?? 0)
                : ($seller_product_total_price[$product->user_id] ?? 0);
        }

        foreach ($carrierModel->carrier_ranges as $carrier_range) {
            if ($itemsWeightOrPrice >= $carrier_range->delimiter1 && $itemsWeightOrPrice < $carrier_range->delimiter2) {
                $rangePrice = $carrier_range->carrier_range_prices->where('zone_id', $user_zone)->first();
                if (!$rangePrice) {
                    return 0;
                }
                $carrier_price = $rangePrice->price;
                return $product->added_by == 'admin'
                    ? ($carrier_price / max(1, count($admin_products)))
                    : ($carrier_price / max(1, count($seller_products[$product->user_id] ?? [])));
            }
        }
        return 0;
    } else {
        if ($product->is_quantity_multiplied && ($shipping_type == 'product_wise_shipping')) {
            return $product->shipping_cost * $cartItem['quantity'];
        }
        return $product->shipping_cost;
    }
}

//return carrier wise shipping cost against seller
if (!function_exists('carrier_base_price')) {
    function carrier_base_price($carts, $carrier_id, $owner_id, $shipping_info = '')
    {
        $shipping = 0;
        foreach ($carts as $key => $cartItem) {
            if ($cartItem->owner_id == $owner_id) {
                $shipping_cost = getShippingCost($carts, $key, $shipping_info, $carrier_id);
                $shipping += $shipping_cost;
            }
        }
        return $shipping;
    }
}

//return seller wise carrier list
if (!function_exists('seller_base_carrier_list')) {
    function seller_base_carrier_list($owner_id, $userId = null, $tempUserId= null, $shipping_info = null, $prefetchedCarts = null)
    {
        $carrier_list = array();
        $cartRelations = kirb_product_cart_relations('product.', false);
        $carts = $prefetchedCarts ?? (($userId != null)
            ? Cart::with($cartRelations)->where('user_id', $userId)->get()
            : Cart::with($cartRelations)->where('temp_user_id', $tempUserId)->get());
        if (count($carts) > 0) {
            $countryId = $shipping_info['country_id'] ?? null;
            $zone = null;
            if ($countryId) {
                $countryKey = 'kirb_country_' . $countryId;
                if (!app()->bound($countryKey)) {
                    app()->instance($countryKey, Country::where('id', $countryId)->first());
                }
                $zone = optional(app($countryKey))->zone_id;
            }
            $carrierKey = 'kirb_active_carriers_zone_' . ($zone ?? 'none');
            if (!app()->bound($carrierKey)) {
                $carrier_query = Carrier::query();
                $carrier_query->whereIn('id', function ($query) use ($zone) {
                    $query->select('carrier_id')->from('carrier_range_prices')
                        ->where('zone_id', $zone);
                })->orWhere('free_shipping', 1);
                app()->instance($carrierKey, $carrier_query->active()->get());
            }
            $carrier_list = app($carrierKey);
        }
        return (new CarrierCollection($carrier_list))->extra($owner_id, $carts, $shipping_info);
    }
}

function timezones()
{
    return array(
        '(GMT-12:00) International Date Line West' => 'Pacific/Kwajalein',
        '(GMT-11:00) Midway Island' => 'Pacific/Midway',
        '(GMT-11:00) Samoa' => 'Pacific/Apia',
        '(GMT-10:00) Hawaii' => 'Pacific/Honolulu',
        '(GMT-09:00) Alaska' => 'America/Anchorage',
        '(GMT-08:00) Pacific Time (US & Canada)' => 'America/Los_Angeles',
        '(GMT-08:00) Tijuana' => 'America/Tijuana',
        '(GMT-07:00) Arizona' => 'America/Phoenix',
        '(GMT-07:00) Mountain Time (US & Canada)' => 'America/Denver',
        '(GMT-07:00) Chihuahua' => 'America/Chihuahua',
        '(GMT-07:00) La Paz' => 'America/Chihuahua',
        '(GMT-07:00) Mazatlan' => 'America/Mazatlan',
        '(GMT-06:00) Central Time (US & Canada)' => 'America/Chicago',
        '(GMT-06:00) Central America' => 'America/Managua',
        '(GMT-06:00) Guadalajara' => 'America/Mexico_City',
        '(GMT-06:00) Mexico City' => 'America/Mexico_City',
        '(GMT-06:00) Monterrey' => 'America/Monterrey',
        '(GMT-06:00) Saskatchewan' => 'America/Regina',
        '(GMT-05:00) Eastern Time (US & Canada)' => 'America/New_York',
        '(GMT-05:00) Indiana (East)' => 'America/Indiana/Indianapolis',
        '(GMT-05:00) Bogota' => 'America/Bogota',
        '(GMT-05:00) Lima' => 'America/Lima',
        '(GMT-05:00) Quito' => 'America/Bogota',
        '(GMT-04:00) Atlantic Time (Canada)' => 'America/Halifax',
        '(GMT-04:00) Caracas' => 'America/Caracas',
        '(GMT-04:00) La Paz' => 'America/La_Paz',
        '(GMT-04:00) Santiago' => 'America/Santiago',
        '(GMT-03:30) Newfoundland' => 'America/St_Johns',
        '(GMT-03:00) Brasilia' => 'America/Sao_Paulo',
        '(GMT-03:00) Buenos Aires' => 'America/Argentina/Buenos_Aires',
        '(GMT-03:00) Georgetown' => 'America/Argentina/Buenos_Aires',
        '(GMT-03:00) Greenland' => 'America/Godthab',
        '(GMT-02:00) Mid-Atlantic' => 'America/Noronha',
        '(GMT-01:00) Azores' => 'Atlantic/Azores',
        '(GMT-01:00) Cape Verde Is.' => 'Atlantic/Cape_Verde',
        '(GMT) Casablanca' => 'Africa/Casablanca',
        '(GMT) Dublin' => 'Europe/London',
        '(GMT) Edinburgh' => 'Europe/London',
        '(GMT) Lisbon' => 'Europe/Lisbon',
        '(GMT) London' => 'Europe/London',
        '(GMT) UTC' => 'UTC',
        '(GMT) Monrovia' => 'Africa/Monrovia',
        '(GMT+01:00) Amsterdam' => 'Europe/Amsterdam',
        '(GMT+01:00) Belgrade' => 'Europe/Belgrade',
        '(GMT+01:00) Berlin' => 'Europe/Berlin',
        '(GMT+01:00) Bern' => 'Europe/Berlin',
        '(GMT+01:00) Bratislava' => 'Europe/Bratislava',
        '(GMT+01:00) Brussels' => 'Europe/Brussels',
        '(GMT+01:00) Budapest' => 'Europe/Budapest',
        '(GMT+01:00) Copenhagen' => 'Europe/Copenhagen',
        '(GMT+01:00) Ljubljana' => 'Europe/Ljubljana',
        '(GMT+01:00) Madrid' => 'Europe/Madrid',
        '(GMT+01:00) Paris' => 'Europe/Paris',
        '(GMT+01:00) Prague' => 'Europe/Prague',
        '(GMT+01:00) Rome' => 'Europe/Rome',
        '(GMT+01:00) Sarajevo' => 'Europe/Sarajevo',
        '(GMT+01:00) Skopje' => 'Europe/Skopje',
        '(GMT+01:00) Stockholm' => 'Europe/Stockholm',
        '(GMT+01:00) Vienna' => 'Europe/Vienna',
        '(GMT+01:00) Warsaw' => 'Europe/Warsaw',
        '(GMT+01:00) West Central Africa' => 'Africa/Lagos',
        '(GMT+01:00) Zagreb' => 'Europe/Zagreb',
        '(GMT+02:00) Athens' => 'Europe/Athens',
        '(GMT+02:00) Bucharest' => 'Europe/Bucharest',
        '(GMT+02:00) Cairo' => 'Africa/Cairo',
        '(GMT+02:00) Harare' => 'Africa/Harare',
        '(GMT+02:00) Helsinki' => 'Europe/Helsinki',
        '(GMT+02:00) Istanbul' => 'Europe/Istanbul',
        '(GMT+02:00) Jerusalem' => 'Asia/Jerusalem',
        '(GMT+02:00) Kyev' => 'Europe/Kiev',
        '(GMT+02:00) Minsk' => 'Europe/Minsk',
        '(GMT+02:00) Pretoria' => 'Africa/Johannesburg',
        '(GMT+02:00) Riga' => 'Europe/Riga',
        '(GMT+02:00) Sofia' => 'Europe/Sofia',
        '(GMT+02:00) Tallinn' => 'Europe/Tallinn',
        '(GMT+02:00) Vilnius' => 'Europe/Vilnius',
        '(GMT+03:00) Baghdad' => 'Asia/Baghdad',
        '(GMT+03:00) Kuwait' => 'Asia/Kuwait',
        '(GMT+03:00) Moscow' => 'Europe/Moscow',
        '(GMT+03:00) Nairobi' => 'Africa/Nairobi',
        '(GMT+03:00) Riyadh' => 'Asia/Riyadh',
        '(GMT+03:00) St. Petersburg' => 'Europe/Moscow',
        '(GMT+03:00) Volgograd' => 'Europe/Volgograd',
        '(GMT+03:30) Tehran' => 'Asia/Tehran',
        '(GMT+04:00) Abu Dhabi' => 'Asia/Muscat',
        '(GMT+04:00) Baku' => 'Asia/Baku',
        '(GMT+04:00) Muscat' => 'Asia/Muscat',
        '(GMT+04:00) Tbilisi' => 'Asia/Tbilisi',
        '(GMT+04:00) Yerevan' => 'Asia/Yerevan',
        '(GMT+04:30) Kabul' => 'Asia/Kabul',
        '(GMT+05:00) Ekaterinburg' => 'Asia/Yekaterinburg',
        '(GMT+05:00) Islamabad' => 'Asia/Karachi',
        '(GMT+05:00) Karachi' => 'Asia/Karachi',
        '(GMT+05:00) Tashkent' => 'Asia/Tashkent',
        '(GMT+05:30) Chennai' => 'Asia/Kolkata',
        '(GMT+05:30) Kolkata' => 'Asia/Kolkata',
        '(GMT+05:30) Mumbai' => 'Asia/Kolkata',
        '(GMT+05:30) New Delhi' => 'Asia/Kolkata',
        '(GMT+05:45) Kathmandu' => 'Asia/Kathmandu',
        '(GMT+06:00) Almaty' => 'Asia/Almaty',
        '(GMT+06:00) Astana' => 'Asia/Dhaka',
        '(GMT+06:00) Dhaka' => 'Asia/Dhaka',
        '(GMT+06:00) Novosibirsk' => 'Asia/Novosibirsk',
        '(GMT+06:00) Sri Jayawardenepura' => 'Asia/Colombo',
        '(GMT+06:30) Rangoon' => 'Asia/Rangoon',
        '(GMT+07:00) Bangkok' => 'Asia/Bangkok',
        '(GMT+07:00) Hanoi' => 'Asia/Bangkok',
        '(GMT+07:00) Jakarta' => 'Asia/Jakarta',
        '(GMT+07:00) Krasnoyarsk' => 'Asia/Krasnoyarsk',
        '(GMT+08:00) Beijing' => 'Asia/Hong_Kong',
        '(GMT+08:00) Chongqing' => 'Asia/Chongqing',
        '(GMT+08:00) Hong Kong' => 'Asia/Hong_Kong',
        '(GMT+08:00) Irkutsk' => 'Asia/Irkutsk',
        '(GMT+08:00) Kuala Lumpur' => 'Asia/Kuala_Lumpur',
        '(GMT+08:00) Perth' => 'Australia/Perth',
        '(GMT+08:00) Singapore' => 'Asia/Singapore',
        '(GMT+08:00) Taipei' => 'Asia/Taipei',
        '(GMT+08:00) Ulaan Bataar' => 'Asia/Irkutsk',
        '(GMT+08:00) Urumqi' => 'Asia/Urumqi',
        '(GMT+09:00) Osaka' => 'Asia/Tokyo',
        '(GMT+09:00) Sapporo' => 'Asia/Tokyo',
        '(GMT+09:00) Seoul' => 'Asia/Seoul',
        '(GMT+09:00) Tokyo' => 'Asia/Tokyo',
        '(GMT+09:00) Yakutsk' => 'Asia/Yakutsk',
        '(GMT+09:30) Adelaide' => 'Australia/Adelaide',
        '(GMT+09:30) Darwin' => 'Australia/Darwin',
        '(GMT+10:00) Brisbane' => 'Australia/Brisbane',
        '(GMT+10:00) Canberra' => 'Australia/Sydney',
        '(GMT+10:00) Guam' => 'Pacific/Guam',
        '(GMT+10:00) Hobart' => 'Australia/Hobart',
        '(GMT+10:00) Melbourne' => 'Australia/Melbourne',
        '(GMT+10:00) Port Moresby' => 'Pacific/Port_Moresby',
        '(GMT+10:00) Sydney' => 'Australia/Sydney',
        '(GMT+10:00) Vladivostok' => 'Asia/Vladivostok',
        '(GMT+11:00) Magadan' => 'Asia/Magadan',
        '(GMT+11:00) New Caledonia' => 'Asia/Magadan',
        '(GMT+11:00) Solomon Is.' => 'Asia/Magadan',
        '(GMT+12:00) Auckland' => 'Pacific/Auckland',
        '(GMT+12:00) Fiji' => 'Pacific/Fiji',
        '(GMT+12:00) Kamchatka' => 'Asia/Kamchatka',
        '(GMT+12:00) Marshall Is.' => 'Pacific/Fiji',
        '(GMT+12:00) Wellington' => 'Pacific/Auckland',
        '(GMT+13:00) Nuku\'alofa' => 'Pacific/Tongatapu'
    );
}

if (!function_exists('app_timezone')) {
    function app_timezone()
    {
        return config('app.timezone');
    }
}

//return file uploaded via uploader
if (!function_exists('uploaded_asset')) {
    function uploaded_asset($id)
    {
        if (empty($id)) {
            return static_asset('assets/img/placeholder.jpg');
        }
        $upload = Cache::remember("upload_record_{$id}", 300, function () use ($id) {
            return Upload::find($id);
        });
        return get_image($upload);
    }
}

if (!function_exists('my_asset')) {
    /**
     * Generate an asset path for the application.
     *
     * @param string $path
     * @param bool|null $secure
     * @return string
     */
    function my_asset($path, $secure = null)
    {
        if (config('filesystems.default') != 'local') {
            return Storage::disk(config('filesystems.default'))->url($path);
        }

        return app('url')->asset('public/' . $path, $secure);
    }
}

if (!function_exists('static_asset')) {
    /**
     * Generate an asset path for the application.
     *
     * @param string $path
     * @param bool|null $secure
     * @return string
     */
    function static_asset($path, $secure = null)
    {
        return app('url')->asset('public/' . $path, $secure);
    }
}


// if (!function_exists('isHttps')) {
//     function isHttps()
//     {
//         return !empty($_SERVER['HTTPS']) && ('on' == $_SERVER['HTTPS']);
//     }
// }

if (!function_exists('getBaseURL')) {
    function getBaseURL()
    {
        $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8000';
        $root = '//' . $host;
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $root .= str_replace(basename($scriptName), '', $scriptName);

        return $root;
    }
}


if (!function_exists('getFileBaseURL')) {
    function getFileBaseURL()
    {
        $driver = (string) config('filesystems.default', 'local');
        if ($driver !== 'local') {
            $url = config("filesystems.disks.{$driver}.url");
            return rtrim((string) $url, '/') . '/';
        }

        return getBaseURL() . 'public/';
    }
}


if (!function_exists('isUnique')) {
    /**
     * Generate an asset path for the application.
     *
     * @param string $path
     * @param bool|null $secure
     * @return string
     */
    function isUnique($email)
    {
        $user = \App\Models\User::where('email', $email)->first();

        if ($user == null) {
            return '1'; // $user = null means we did not get any match with the email provided by the user inside the database
        } else {
            return '0';
        }
    }
}

if (!function_exists('get_setting')) {
    function get_setting($key, $default = null, $lang = false)
    {
        if (!app()->bound('kirb_settings_map')) {
            app()->scoped('kirb_settings_map', function () {
                return Cache::remember('business_settings_map', 86400, function () {
                    $first = [];
                    $byLang = [];
                    foreach (BusinessSetting::select(['type', 'lang', 'value'])->get() as $row) {
                        if (!array_key_exists($row->type, $first)) {
                            $first[$row->type] = $row->value;
                        }
                        if ($row->lang !== null && $row->lang !== '') {
                            if (!isset($byLang[$row->type][$row->lang])) {
                                $byLang[$row->type][$row->lang] = $row->value;
                            }
                        }
                    }
                    return ['first' => $first, 'by_lang' => $byLang];
                });
            });
        }
        $map = app('kirb_settings_map');

        if ($lang == false) {
            return array_key_exists($key, $map['first']) ? $map['first'][$key] : $default;
        }
        if (isset($map['by_lang'][$key]) && array_key_exists($lang, $map['by_lang'][$key])) {
            return $map['by_lang'][$key][$lang];
        }
        return array_key_exists($key, $map['first']) ? $map['first'][$key] : $default;
    }
}

function hex2rgba($color, $opacity = false)
{
    $default = 'rgb(230,46,4)';
    if (empty($color)) {
        return $default;
    }
    if ($color[0] === '#') {
        $color = substr($color, 1);
    }
    if (strlen($color) === 6) {
        $hex = [$color[0] . $color[1], $color[2] . $color[3], $color[4] . $color[5]];
    } elseif (strlen($color) === 3) {
        $hex = [$color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2]];
    } else {
        return $default;
    }
    $rgb = array_map('hexdec', $hex);
    if ($opacity) {
        if (abs($opacity) > 1) {
            $opacity = 1.0;
        }
        return 'rgba(' . implode(',', $rgb) . ',' . $opacity . ')';
    }
    return 'rgb(' . implode(',', $rgb) . ')';
}

if (!function_exists('isAdmin')) {
    function isAdmin()
    {
        if (Auth::check() && (Auth::user()->user_type == 'admin' || Auth::user()->user_type == 'staff')) {
            return true;
        }
        return false;
    }
}

if (!function_exists('isSeller')) {
    function isSeller()
    {
        if (Auth::check() && Auth::user()->user_type == 'seller') {
            return true;
        }
        return false;
    }
}

if (!function_exists('isCustomer')) {
    function isCustomer()
    {
        if (Auth::check() && Auth::user()->user_type == 'customer') {
            return true;
        }
        return false;
    }
}

if (!function_exists('formatBytes')) {
    function formatBytes($bytes, $precision = 2)
    {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        // Uncomment one of the following alternatives
        $bytes /= pow(1024, $pow);
        // $bytes /= (1 << (10 * $pow));

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}

// duplicates m$ excel's ceiling function
if (!function_exists('ceiling')) {
    function ceiling($number, $significance = 1)
    {
        return (is_numeric($number) && is_numeric($significance)) ? (ceil($number / $significance) * $significance) : false;
    }
}

//for api
if (!function_exists('get_images_path')) {
    function get_images_path($given_ids, $with_trashed = false)
    {
        $paths = [];
        foreach (explode(',', $given_ids) as $id) {
            $paths[] = uploaded_asset($id);
        }

        return $paths;
    }
}

//for api
if (!function_exists('checkout_done')) {
    function checkout_done($combined_order_id, $payment)
    {
        $combined_order = CombinedOrder::find($combined_order_id);

        foreach ($combined_order->orders as $key => $order) {
            $placed = DB::transaction(function () use ($order, $payment) {
                $order = Order::whereKey($order->id)->lockForUpdate()->first();
                // gateways repeat their message; only the first one counts
                if (!$order || $order->payment_status === 'paid') {
                    return null;
                }
                $order->payment_status = 'paid';
                $order->payment_details = $payment;
                $order->save();

                if ($order->delivery_status === 'cancelled') {
                    $order->returnPaymentAfterCancel();
                    return null;
                }
                try {
                    calculateCommissionAffilationClubPoint($order);
                } catch (\Exception $e) {
                    report($e);
                }

                return $order;
            });

            if ($placed) {
                try {
                    NotificationUtility::sendOrderPlacedNotification($placed);
                } catch (\Exception $e) {
                }
            }
        }
    }
}

// get user total ordered products
if (!function_exists('get_user_total_ordered_products')) {
    function get_user_total_ordered_products()
    {
        $orders_query = Order::query();
        $orders       = $orders_query->where('user_id', Auth::user()->id)->get();
        $total        = 0;
        foreach ($orders as $order) {
            $total += count($order->orderDetails);
        }
        return $total;
    }
}

//for api
if (!function_exists('wallet_payment_done')) {
    function wallet_payment_done($user_id, $amount, $payment_method, $payment_details)
    {
        $user = \App\Models\User::find($user_id);
        $user->balance = $user->balance + $amount;
        $user->save();

        $wallet = new Wallet;
        $wallet->user_id = $user->id;
        $wallet->amount = $amount;
        $wallet->payment_method = $payment_method;
        $wallet->payment_details = $payment_details;
        $wallet->save();
    }
}

if (!function_exists('purchase_payment_done')) {
    function purchase_payment_done($user_id, $package_id)
    {
        $user = User::findOrFail($user_id);
        $user->customer_package_id = $package_id;
        $customer_package = CustomerPackage::findOrFail($package_id);
        $user->remaining_uploads += $customer_package->product_upload;
        $user->save();

        return 'success';
    }
}

if (!function_exists('seller_purchase_payment_done')) {
    function seller_purchase_payment_done($user_id, $seller_package_id, $amount, $payment_method, $payment_details)
    {
        $seller = Shop::where('user_id', $user_id)->first();
        $seller->seller_package_id = $seller_package_id;
        $seller_package = SellerPackage::findOrFail($seller_package_id);
        $seller->product_upload_limit = $seller_package->product_upload_limit;
        $start = $seller->package_invalid_at && strtotime($seller->package_invalid_at) > time() ? $seller->package_invalid_at : date('Y-m-d');
        $seller->package_invalid_at = date('Y-m-d', strtotime($start . ' +' . $seller_package->duration . 'days'));
        $seller->save();

        $seller_package = new SellerPackagePayment();
        $seller_package->user_id = $user_id;
        $seller_package->seller_package_id = $seller_package_id;
        $seller_package->payment_method = $payment_method;
        $seller_package->payment_details = $payment_details;
        $seller_package->approval = 1;
        $seller_package->offline_payment = 2;
        $seller_package->save();
    }
}

if (!function_exists('customer_purchase_payment_done')) {
    function customer_purchase_payment_done($user_id, $customer_package_id)
    {
        $user = User::findOrFail($user_id);
        $user->customer_package_id = $customer_package_id;
        $customer_package = CustomerPackage::findOrFail($customer_package_id);
        $user->remaining_uploads += $customer_package->product_upload;
        $user->save();
    }
}

if (!function_exists('product_restock')) {
    function product_restock($orderDetail)
    {
        $variant = $orderDetail->variation;
        if ($orderDetail->variation == null) {
            $variant = '';
        }

        $product_stock = ProductStock::where('product_id', $orderDetail->product_id)
            ->where('variant', $variant)
            ->first();

        if ($product_stock != null && (!in_array($orderDetail->delivery_status, ['delivered', 'cancelled']))) {
            $product = $product_stock->product;
            $product->num_of_sale -= $orderDetail->quantity;
            // checkout lowers this total along with the variant's stock, so give both back
            $product->current_stock += $orderDetail->quantity;
            $product->save();
            
            $product_stock->qty += $orderDetail->quantity;
            $product_stock->save();
        }
    }
}

//Commission Calculation
if (!function_exists('calculateCommissionAffilationClubPoint')) {
    function calculateCommissionAffilationClubPoint($order)
    {
        // the money of a cancelled order goes back to the buyer, so nobody earns on it
        if ($order->delivery_status === 'cancelled') {
            return;
        }

        (new CommissionController)->calculateCommission($order);

        if (addon_is_activated('affiliate_system')) {
            (new AffiliateController)->processAffiliatePoints($order);
        }

        if (addon_is_activated('club_point')) {
            if ($order->user != null) {
                (new ClubPointController)->processClubPoints($order);
            }
        }

        $order->commission_calculated = 1;
        $order->save();
    }
}

// Addon Activation Check
if (!function_exists('phone_signup_available')) {
    /** Phone sign-up needs a text code, so it is off while the store cannot send texts (`sms_unavailable`). */
    function phone_signup_available(): bool
    {
        return addon_is_activated('otp_system') && get_setting('sms_unavailable') != 1;
    }
}

if (!function_exists('delivery_staff_enabled')) {
    /** The store's own delivery staff, switched on from Admin > Delivery Staff. */
    function delivery_staff_enabled(): bool
    {
        return get_setting('delivery_staff_enabled') == 1;
    }
}

if (!function_exists('addon_is_activated')) {
    function addon_is_activated($identifier, $default = null)
    {
        if (!app()->bound('kirb_addons_map')) {
            app()->scoped('kirb_addons_map', function () {
                return Cache::remember('addons_map_v1', 86400, function () {
                    $out = [];
                    foreach (Addon::select(['unique_identifier', 'activated'])->get() as $addon) {
                        if ((int) $addon->activated === 1) {
                            $out[$addon->unique_identifier] = true;
                        }
                    }
                    return $out;
                });
            });
        }
        $map = app('kirb_addons_map');

        return isset($map[$identifier]);
    }
}

// Addon Activation Check
if (!function_exists('seller_package_validity_check')) {
    function seller_package_validity_check($user_id = null)
    {
        $user = $user_id == null ? \App\Models\User::find(Auth::user()->id) : \App\Models\User::find($user_id);
        $shop = $user->shop;
        $package_validation = false;
        if (
            $shop->product_upload_limit > $shop->user->products()->count()
            && $shop->package_invalid_at != null
            && Carbon::now()->diffInDays(Carbon::parse($shop->package_invalid_at), false) >= 0
        ) {
            $package_validation = true;
        }

        return $package_validation;
        // Ture = Seller package is valid and seller has the product upload limit
        // False = Seller package is invalid or seller product upload limit exists.
    }
}

// Get URL params
if (!function_exists('get_url_params')) {
    function get_url_params($url, $key)
    {
        $query_str = parse_url($url, PHP_URL_QUERY);
        parse_str($query_str, $query_params);

        return $query_params[$key] ?? '';
    }
}

// get Admin
if (!function_exists('get_admin')) {
    function get_admin()
    {
        return Cache::remember('admin_user_record', 300, function () {
            return User::where('user_type', 'admin')->first();
        });
    }
}

// Get slider images
if (!function_exists('get_slider_images')) {
    function get_slider_images($ids)
    {
        if (empty($ids) || !is_array($ids)) {
            return collect();
        }
        $cacheKey = 'slider_uploads_' . md5(json_encode($ids));
        return Cache::remember($cacheKey, 300, function () use ($ids) {
            return Upload::whereIn('id', $ids)->get();
        });
    }
}

if (!function_exists('get_valid_home_banners')) {
    /**
     * Decode home banner image IDs and links, skipping entries whose upload resolves to the placeholder.
     */
    function get_valid_home_banners(?string $imagesJson, ?string $linksJson): array
    {
        $imageIds = json_decode((string) $imagesJson, true);
        if (!is_array($imageIds) || empty($imageIds)) {
            return [];
        }

        $links = json_decode((string) $linksJson, true);
        $links = is_array($links) ? $links : [];
        $placeholder = static_asset('assets/img/placeholder.jpg');
        $items = [];

        foreach ($imageIds as $key => $uploadId) {
            $src = uploaded_asset($uploadId);
            if ($src !== $placeholder) {
                $items[] = [
                    'src' => $src,
                    'link' => $links[$key] ?? '',
                ];
            }
        }

        return $items;
    }
}

if (!function_exists('get_featured_flash_deal')) {
    function get_featured_flash_deal()
    {
        $flash_deal_query = FlashDeal::query();
        $featured_flash_deal = $flash_deal_query->isActiveAndFeatured()
            ->where('start_date', '<=', strtotime(date('Y-m-d H:i:s')))
            ->where('end_date', '>=', strtotime(date('Y-m-d H:i:s')))
            ->first();

        return $featured_flash_deal;
    }
}

if (!function_exists('get_flash_deal_products')) {
    function get_flash_deal_products($flash_deal_id)
    {
        $flash_deal_product_query = FlashDealProduct::query();
        $flash_deal_product_query->where('flash_deal_id', $flash_deal_id);
        $flash_deal_products = $flash_deal_product_query->with('product')->orderBy('id', 'desc')->limit(10)->get();

        return $flash_deal_products;
    }
}

if (!function_exists('get_active_flash_deals')) {
    function get_active_flash_deals()
    {
        $activated_flash_deal_query = FlashDeal::query();
        $activated_flash_deal_query = $activated_flash_deal_query->where("status", 1);

        return $activated_flash_deal_query->get();
    }
}

if (!function_exists('get_active_taxes')) {
    function get_active_taxes()
    {
        return Cache::remember('active_taxes_v1', 300, function () {
            return Tax::query()->where('tax_status', 1)->get();
        });
    }
}

if (!function_exists('get_system_language')) {
    function get_system_language()
    {
        return get_session_language();
    }
}

if (!function_exists('get_all_active_language')) {
    function get_all_active_language()
    {
        return Cache::remember('active_languages_v1', 300, function () {
            return Language::where('status', 1)->get();
        });
    }
}

// get Session langauge
if (!function_exists('get_session_language')) {
    function get_session_language()
    {
        $code = Session::get('locale', Config::get('app.locale'));
        $languages = Cache::remember('all_languages_v1', 300, function () {
            return Language::all();
        });

        return $languages->firstWhere('code', $code)
            ?? $languages->firstWhere('code', Config::get('app.locale', 'en'))
            ?? $languages->first();
    }
}

if (!function_exists('get_system_currency')) {
    function get_system_currency()
    {
        if (Session::has('currency_code')) {
            if (!app()->bound('kirb_currencies_by_code')) {
                app()->scoped('kirb_currencies_by_code', function () {
                    return Cache::remember('all_currencies_by_code_v1', 300, function () {
                        return Currency::all()->keyBy('code');
                    });
                });
            }
            $currency = app('kirb_currencies_by_code')->get(Session::get('currency_code'));
            if ($currency) {
                return $currency;
            }
        }

        return get_system_default_currency();
    }
}

if (!function_exists('get_all_active_currency')) {
    function get_all_active_currency()
    {
        return Cache::remember('active_currencies_v1', 300, function () {
            return Currency::query()->where('status', 1)->get();
        });
    }
}

if (!function_exists('kirb_product_cart_relations')) {
    function kirb_product_cart_relations(string $prefix = '', bool $includeThumbnail = true): array
    {
        $relations = [
            $prefix . 'stocks',
            $prefix . 'taxes',
            $prefix . 'product_translations',
        ];
        if ($includeThumbnail) {
            array_unshift($relations, $prefix . 'thumbnail');
        }
        if (addon_is_activated('wholesale')) {
            $relations[] = $prefix . 'stocks.wholesalePrices';
        }
        return $relations;
    }
}

if (!function_exists('get_single_product')) {
    function get_single_product($product_id)
    {
        if (!$product_id) {
            return null;
        }
        $key = 'kirb_single_product_' . $product_id;
        if (!app()->bound($key)) {
            $product = Product::query()
                ->with(kirb_product_cart_relations())
                ->find($product_id);
            app()->instance($key, $product);
        }
        return app($key);
    }
}

// get multiple Products
if (!function_exists('get_multiple_products')) {
    function get_multiple_products($product_ids)
    {
        $products_query = Product::query();
        return $products_query->whereIn('id', $product_ids)->get();
    }
}

// get cached product count and min/max unit price stats in a single query
if (!function_exists('get_product_price_stats')) {
    function get_product_price_stats($user_id = null)
    {
        $ver = (int) Cache::get('products_cache_ver', 1);
        $scope = $user_id ? "user_{$user_id}" : 'all';
        $cacheKey = "product_price_stats_v{$ver}_{$scope}";

        return Cache::remember($cacheKey, 300, function () use ($user_id) {
            $product_query = Product::query();
            if ($user_id) {
                $product_query->where('user_id', $user_id);
            }
            $row = $product_query->isApprovedPublished()
                ->selectRaw('COUNT(*) as product_count, MIN(unit_price) as min_price, MAX(unit_price) as max_price')
                ->first();

            return [
                'count' => (int) ($row->product_count ?? 0),
                'min_price' => $row->min_price ?? 0,
                'max_price' => $row->max_price ?? 0,
            ];
        });
    }
}

// get count of products
if (!function_exists('get_products_count')) {
    function get_products_count($user_id = null)
    {
        return get_product_price_stats($user_id)['count'];
    }
}

// get minimum unit price of products
if (!function_exists('get_product_min_unit_price')) {
    function get_product_min_unit_price($user_id = null)
    {
        return get_product_price_stats($user_id)['min_price'];
    }
}

// get maximum unit price of products
if (!function_exists('get_product_max_unit_price')) {
    function get_product_max_unit_price($user_id = null)
    {
        return get_product_price_stats($user_id)['max_price'];
    }
}

if (!function_exists('get_featured_products')) {
    function get_featured_products()
    {
        return Cache::remember('featured_products', 3600, function () {
            $product_query = Product::query()->with(['thumbnail', 'taxes', 'stocks', 'product_translations']);
            return filter_products($product_query->where('featured', '1'))->latest()->limit(12)->get();
        });
    }
}

if (!function_exists('get_best_selling_products')) {
    function get_best_selling_products($limit, $user_id = null)
    {
        $ver = (int) Cache::get('products_cache_ver', 1);
        $scope = $user_id ? "user_{$user_id}" : 'all';
        $cacheKey = "best_selling_products_v{$ver}_{$limit}_{$scope}";

        return Cache::remember($cacheKey, 300, function () use ($limit, $user_id) {
            $product_query = Product::query()->with(['thumbnail', 'taxes', 'stocks', 'product_translations']);
            if ($user_id) {
                $product_query->where('user_id', $user_id);
            }
            return filter_products($product_query->orderBy('num_of_sale', 'desc'))
                ->limit($limit)
                ->get();
        });
    }
}

// Get Seller Products
if (!function_exists('get_all_sellers')) {
    function get_all_sellers()
    {
        $seller_query = Seller::query();
        return $seller_query->get();
    }
}

// Get Seller Products
if (!function_exists('get_seller_products')) {
    function get_seller_products($user_id)
    {
        $product_query = Product::query();
        return $product_query->where('user_id', $user_id)->isApprovedPublished()->orderBy('created_at', 'desc')->limit(15)->get();
    }
}

// Get Seller Best Selling Products
if (!function_exists('get_shop_best_selling_products')) {
    function get_shop_best_selling_products($user_id)
    {
        $product_query = Product::query();
        return $product_query->where('user_id', $user_id)->isApprovedPublished()->orderBy('num_of_sale', 'desc')->paginate(24);
    }
}

// Get all auction Products
if (!function_exists('get_all_auction_products')) {
    function get_auction_products($limit = null, $paginate = null)
    {
        $buildQuery = function () {
            $product_query = Product::query()->with(['thumbnail', 'taxes', 'product_translations', 'bids']);
            $products = $product_query->latest()->isApprovedPublished()->where('auction_product', 1);
            if (get_setting('seller_auction_product') == 0) {
                $products = $products->where('added_by', 'admin');
            }
            return $products->where('auction_start_date', '<=', strtotime('now'))
                ->where('auction_end_date', '>=', strtotime('now'));
        };

        if ($limit) {
            return Cache::remember("auction_products_v1_{$limit}", 60, function () use ($buildQuery, $limit) {
                return $buildQuery()->limit($limit)->get();
            });
        } elseif ($paginate) {
            return $buildQuery()->paginate($paginate);
        }
        return $buildQuery()->get();
    }
}

//Get similiar classified products
if (!function_exists('get_similiar_classified_products')) {
    function get_similiar_classified_products($category_id = '', $product_id = '', $limit = '')
    {
        $classified_product_query = CustomerProduct::query();
        if ($category_id) {
            $classified_product_query->where('category_id', $category_id);
        }
        if ($product_id) {
            $classified_product_query->where('id', '!=', $product_id);
        }
        $classified_product_query->isActiveAndApproval();
        if ($limit) {
            $classified_product_query->take($limit);
        }

        return $classified_product_query->get();
    }
}

//Get home page classified products
if (!function_exists('get_home_page_classified_products')) {
    function get_home_page_classified_products($limit = '')
    {
        return Cache::remember("home_classified_products_v1_{$limit}", 300, function () use ($limit) {
            $classified_product_query = CustomerProduct::query()->with('user', 'thumbnail');
            $classified_product_query->isActiveAndApproval();
            if ($limit) {
                $classified_product_query->take($limit);
            }

            return $classified_product_query->get();
        });
    }
}

// Customers Last viewed Products
if (!function_exists('lastViewedProducts')) {
    function lastViewedProducts($product_id)
    {
        $authUserId = auth()->user()->id;
        $lastViewedProduct = LastViewedProduct::firstOrCreate([
            'user_id' => $authUserId,
            'product_id' => $product_id
        ]);
        $lastViewedProduct->touch();

        $lastViewedProductsCount = LastViewedProduct::where('user_id', $authUserId)->count();
        if($lastViewedProductsCount > 12) {
            $deleteRow = $lastViewedProductsCount - 12;
            $oldestIds = LastViewedProduct::where('user_id', $authUserId)
                ->orderBy('updated_at', 'asc')
                ->limit($deleteRow)
                ->pluck('id');
            if ($oldestIds->isNotEmpty()) {
                LastViewedProduct::whereIn('id', $oldestIds)->delete();
            }
        }
        app()->forgetInstance('kirb_last_viewed_' . $authUserId);
    }
}

// get auth users last viewed Products
if (!function_exists('getLastViewedProducts')) {
    function getLastViewedProducts()
    {
        $userId = auth()->id();
        if (!$userId) {
            return collect();
        }
        $key = 'kirb_last_viewed_' . $userId;
        if (!app()->bound($key)) {
            $verified_sellers = verified_sellers_id();

            $items = LastViewedProduct::with([
                'product.thumbnail',
                'product.taxes',
                'product.stocks',
                'product.product_translations',
            ])
                ->where('user_id', $userId)
                ->orderBy('updated_at', 'desc')
                ->whereIn("product_id", function ($query) use ($verified_sellers) {
                    $query->select('id')
                        ->from('products')
                        ->where('approved', '1')->where('published', 1)
                        ->when(!addon_is_activated('wholesale') ,function ($q1){
                            $q1->where('wholesale_product', 0);
                        })
                        ->when(!addon_is_activated('auction') ,function ($q2){
                            $q2->where('auction_product', 0);
                        })
                        ->when(get_setting('vendor_system_activation') == 0 ,function ($q3){
                            $q3->where('added_by', 'admin');
                        })
                        ->when(get_setting('vendor_system_activation') == 1 ,function ($q4) use ($verified_sellers){
                            $q4->where(function ($p1) use ($verified_sellers) {
                                $p1->where('added_by', 'admin')->orWhere(function ($p2) use ($verified_sellers) {
                                    $p2->whereIn('user_id', $verified_sellers);
                                });
                            });
                        });
                })
                ->limit(12)
                ->get();

            app()->instance($key, $items);
        }

        return app($key);
    }
}

// Get related product
if (!function_exists('get_related_products')) {
    function get_related_products($product)
    {
        $productSelectionType = $product->frequently_bought_selection_type;
        if (!in_array($productSelectionType, ['product', 'category'], true)) {
            return collect();
        }

        $ver = (int) Cache::get('products_cache_ver', 1);
        $cacheKey = "related_products_pool_v{$ver}_{$productSelectionType}_{$product->id}";

        $pool = Cache::remember($cacheKey, 300, function () use ($product, $productSelectionType) {
            if ($productSelectionType === 'product') {
                $fqbProductIds = $product->frequently_bought_products()
                    ->whereNull('category_id')
                    ->pluck('frequently_bought_product_id')
                    ->filter()
                    ->values()
                    ->toArray();

                if (empty($fqbProductIds)) {
                    return collect();
                }

                return filter_products(
                    Product::query()->with(['thumbnail', 'taxes', 'stocks', 'product_translations'])->whereIn('id', $fqbProductIds)
                )->get();
            }

            $fqb_product_category = $product->frequently_bought_products()->whereNotNull('category_id')->first();
            $fqbCategoryID = $fqb_product_category ? $fqb_product_category->category_id : null;
            if ($fqbCategoryID === null) {
                return collect();
            }

            $category = Category::with('childrenCategories')->find($fqbCategoryID);
            if ($category === null) {
                return collect();
            }

            $fqbProducts = $category->products()
                ->with(['thumbnail', 'taxes', 'stocks', 'product_translations'])
                ->where('products.id', '!=', $product->id);
            $fqbProducts = $product->added_by == 'admin'
                ? $fqbProducts->where('added_by', 'admin')
                : $fqbProducts->where('user_id', $product->user_id);

            return filter_products($fqbProducts)->latest('products.id')->take(30)->get();
        });

        if ($productSelectionType === 'category' && $pool->isNotEmpty()) {
            return $pool->shuffle()->take(10);
        }

        return $pool;
    }
}

// Get all brands
if (!function_exists('get_all_brands')) {
    function get_all_brands()
    {
        $ver = (int) Cache::get('brands_cache_ver', 1);
        return Cache::remember("all_brands_list_v{$ver}", 300, function () {
            return Brand::query()->with('brand_translations')->get();
        });
    }
}

// Get single brands
if (!function_exists('get_brands')) {
    function get_brands($brand_ids)
    {
        $ids = array_values(array_unique(array_filter((array) $brand_ids)));
        if (empty($ids)) {
            return collect();
        }
        $ver = (int) Cache::get('brands_cache_ver', 1);
        $cacheKey = "brands_by_ids_v{$ver}_" . md5(json_encode($ids));
        return Cache::remember($cacheKey, 300, function () use ($ids) {
            return Brand::query()->with('brandLogo')->whereIn('id', $ids)->get();
        });
    }
}

// Get single brands
if (!function_exists('get_single_brand')) {
    function get_single_brand($brand_id)
    {
        if (!$brand_id) {
            return null;
        }
        $ver = (int) Cache::get('brands_cache_ver', 1);
        $cached = Cache::remember("single_brand_v{$ver}_{$brand_id}", 300, function () use ($brand_id) {
            return Brand::query()->find($brand_id) ?: false;
        });
        return $cached instanceof Brand ? $cached : null;
    }
}

// Get Brands by products
if (!function_exists('get_brands_by_products')) {
    function get_brands_by_products($usrt_id)
    {
        $product_query = Product::query();
        $brand_ids =  $product_query->where('user_id', $usrt_id)->isApprovedPublished()->whereNotNull('brand_id')->pluck('brand_id')->toArray();

        $brand_query = Brand::query();
        return $brand_query->whereIn('id', $brand_ids)->get();
    }
}

// Get category
if (!function_exists('get_category')) {
    function get_category($category_ids)
    {
        $ids = array_values(array_unique(array_filter((array) $category_ids)));
        if (empty($ids)) {
            return collect();
        }
        $ver = (int) Cache::get('categories_cache_ver', 1);
        $cacheKey = "categories_by_ids_v{$ver}_" . md5(json_encode($ids));
        return Cache::remember($cacheKey, 300, function () use ($ids) {
            return Category::query()->with('coverImage')->whereIn('id', $ids)->get();
        });
    }
}

// Get single category
if (!function_exists('get_single_category')) {
    function get_single_category($category_id)
    {
        if (!$category_id) {
            return null;
        }
        $ver = (int) Cache::get('categories_cache_ver', 1);
        $cached = Cache::remember("single_category_v{$ver}_{$category_id}", 300, function () use ($category_id) {
            return Category::query()->with('coverImage')->find($category_id) ?: false;
        });
        return $cached instanceof Category ? $cached : null;
    }
}

// Get categories by level zero
if (!function_exists('get_level_zero_categories')) {
    function get_level_zero_categories()
    {
        if (!app()->bound('kirb_level_zero_categories')) {
            app()->scoped('kirb_level_zero_categories', function () {
                return Cache::remember('level_zero_categories_v1', 300, function () {
                    return Category::query()->with(['coverImage', 'catIcon'])->where('level', 0)->orderBy('order_level', 'desc')->get();
                });
            });
        }
        return app('kirb_level_zero_categories');
    }
}

// Get categories by products
if (!function_exists('get_categories_by_products')) {
    function get_categories_by_products($user_id)
    {
        $product_query = Product::query();
        $category_ids = $product_query->where('user_id', $user_id)->isApprovedPublished()->pluck('category_id')->toArray();

        $category_query = Category::query();
        return $category_query->whereIn('id', $category_ids)->get();
    }
}

// Get single Color name
if (!function_exists('get_single_color_name')) {
    function get_single_color_name($color)
    {
        $color_query = Color::query();
        return $color_query->where('code', $color)->first()->name;
    }
}

// Get single Attribute
if (!function_exists('get_single_attribute_name')) {
    function get_single_attribute_name($attribute)
    {
        $attribute_query = Attribute::query();
        return $attribute_query->find($attribute)->getTranslation('name');
    }
}

if (!function_exists('forget_user_cart_cache')) {
    function forget_user_cart_cache($userId = null, $tempUserId = null): void
    {
        if ($userId !== null) {
            app()->forgetInstance('kirb_user_cart_u_' . $userId);
        } elseif (auth()->check()) {
            app()->forgetInstance('kirb_user_cart_u_' . Auth::id());
        }

        if ($tempUserId !== null && $tempUserId !== '') {
            app()->forgetInstance('kirb_user_cart_t_' . $tempUserId);
        } elseif (Session::has('temp_user_id')) {
            app()->forgetInstance('kirb_user_cart_t_' . Session::get('temp_user_id'));
        }
    }
}

// Get user cart
if (!function_exists('get_user_cart')) {
    function get_user_cart()
    {
        $userId = Auth::id();
        if ($userId !== null) {
            $cacheKey = 'kirb_user_cart_u_' . $userId;
        } else {
            $tempUserId = Session::get('temp_user_id');
            if (!$tempUserId) {
                return collect();
            }
            $cacheKey = 'kirb_user_cart_t_' . $tempUserId;
        }

        if (!app()->bound($cacheKey)) {
            $query = Cart::with(kirb_product_cart_relations('product.'));
            if ($userId !== null) {
                $query->where('user_id', $userId);
            } else {
                $query->where('temp_user_id', $tempUserId);
            }
            $carts = $query->get();

            foreach ($carts as $cartItem) {
                if ($cartItem->relationLoaded('product') && $cartItem->product) {
                    app()->instance('kirb_single_product_' . $cartItem->product->id, $cartItem->product);
                }
            }

            app()->instance($cacheKey, $carts);
        }

        return app($cacheKey);
    }
}

// Get user Wishlist
if (!function_exists('get_user_wishlist')) {
    function get_user_wishlist()
    {
        $wishlist_query = Wishlist::query();
        return $wishlist_query->where('user_id', Auth::user()->id)->get();
    }
}

if (!function_exists('get_user_wishlist_count')) {
    function get_user_wishlist_count(): int
    {
        $userId = Auth::id();
        if (!$userId) {
            return 0;
        }
        $key = 'kirb_user_wishlist_count_' . $userId;
        if (!app()->bound($key)) {
            app()->instance($key, (int) Wishlist::where('user_id', $userId)->count());
        }
        return (int) app($key);
    }
}

if (!function_exists('get_user_unread_notifications_summary')) {
    function get_user_unread_notifications_summary(int $limit = 10): array
    {
        $user = Auth::user();
        if (!$user) {
            return ['count' => 0, 'items' => collect()];
        }
        $key = 'kirb_user_unread_notif_' . $user->id . '_' . $limit;
        if (!app()->bound($key)) {
            $count = (int) $user->unreadNotifications()->count();
            $items = $count > 0
                ? $user->unreadNotifications()->latest()->limit($limit)->get()
                : collect();
            app()->instance($key, ['count' => $count, 'items' => $items]);
        }
        return app($key);
    }
}

//Get best seller
if (!function_exists('get_best_sellers')) {
    function get_best_sellers($limit = '')
    {
        $ver = (int) Cache::get('best_sellers_cache_ver', 1);
        $cacheKey = "best_selers_v{$ver}_{$limit}";
        return Cache::remember($cacheKey, 300, function () use ($limit) {
            $query = Shop::where('verification_status', 1)->orderBy('num_of_sale', 'desc');
            if ($limit !== '' && $limit !== null) {
                $query->take((int) $limit);
            }
            return $query->get();
        });
    }
}

//Get users followed sellers
if (!function_exists('get_followed_sellers')) {
    function get_followed_sellers()
    {
        $followed_seller_query = FollowSeller::query();
        return $followed_seller_query->where('user_id', Auth::user()->id)->pluck('shop_id')->toArray();
    }
}

// Get Order Details
if (!function_exists('get_order_details')) {
    function get_order_details($order_id)
    {
        $order_detail_query = OrderDetail::query();
        return  $order_detail_query->find($order_id);
    }
}

// Get Order Details
if (!function_exists('get_order_details_by_product')) {
    function get_order_details_by_product($product_id)
    {
        $order_detail_query = OrderDetail::query();
        return  $order_detail_query->where('product_id', $product_id)->first();
    }
}

// Get Order Details by review
if (!function_exists('get_order_details_by_review')) {
    function get_order_details_by_review($review)
    {
        if (!$review || !$review->product_id || !$review->user_id) {
            return null;
        }
        $ver = (int) Cache::get('reviews_cache_ver', 1);
        $cacheKey = "order_detail_review_v{$ver}_{$review->product_id}_{$review->user_id}";
        $cached = Cache::remember($cacheKey, 300, function () use ($review) {
            return OrderDetail::query()->with(['order' => function ($q) use ($review) {
                $q->where('user_id', $review->user_id);
            }])->where('product_id', $review->product_id)->where('delivery_status', 'delivered')->first() ?: false;
        });
        return $cached instanceof OrderDetail ? $cached : null;
    }
}


// Get user total expenditure
if (!function_exists('get_user_total_expenditure')) {
    function get_user_total_expenditure()
    {
        $user_expenditure_query = Order::query();
        return  $user_expenditure_query->where('user_id', Auth::user()->id)->where('payment_status', 'paid')->sum('grand_total');
    }
}

// Get count by delivery viewed
if (!function_exists('get_count_by_delivery_viewed')) {
    function get_count_by_delivery_viewed()
    {
        $order_query = Order::query();
        return  $order_query->where('user_id', Auth::user()->id)->where('delivery_viewed', 0)->get()->count();
    }
}

// Get delivery boy info
if (!function_exists('get_delivery_boy_info')) {
    function get_delivery_boy_info()
    {
        $delivery_boy_info_query = DeliveryBoy::query();
        return  $delivery_boy_info_query->where('user_id', Auth::user()->id)->first();
    }
}

// Get count by completed delivery
if (!function_exists('get_delivery_boy_total_completed_delivery')) {
    function get_delivery_boy_total_completed_delivery()
    {
        $delivery_boy_delivery_query = Order::query();
        return  $delivery_boy_delivery_query->where('assign_delivery_boy', Auth::user()->id)
            ->where('delivery_status', 'delivered')
            ->count();
    }
}

// Get count by pending delivery
if (!function_exists('get_delivery_boy_total_pending_delivery')) {
    function get_delivery_boy_total_pending_delivery()
    {
        $delivery_boy_delivery_query = Order::query();
        return  $delivery_boy_delivery_query->where('assign_delivery_boy', Auth::user()->id)
            ->where('delivery_status', '!=', 'delivered')
            ->where('delivery_status', '!=', 'cancelled')
            ->where('cancel_request', '0')
            ->count();
    }
}

// Get count by cancelled delivery
if (!function_exists('get_delivery_boy_total_cancelled_delivery')) {
    function get_delivery_boy_total_cancelled_delivery()
    {
        $delivery_boy_delivery_query = Order::query();
        return  $delivery_boy_delivery_query->where('assign_delivery_boy', Auth::user()->id)
            ->where('delivery_status', 'cancelled')
            ->count();
    }
}

// Get count by payment status viewed
if (!function_exists('get_order_info')) {
    function get_order_info($order_id = null)
    {
        $order_query = Order::query();
        return  $order_query->where('id', $order_id)->first();
    }
}

// Get count by payment status viewed
if (!function_exists('get_user_order_by_id')) {
    function get_user_order_by_id($order_id = null)
    {
        $order_query = Order::query();
        return  $order_query->where('id', $order_id)->where('user_id', Auth::user()->id)->first();
    }
}

// Get Auction Product Bid Info
if (!function_exists('get_auction_product_bid_info')) {
    function get_auction_product_bid_info($bid_id = null)
    {
        $product_bid_info_query = AuctionProductBid::query();
        return  $product_bid_info_query->where('id', $bid_id)->first();
    }
}

// Get count by payment status viewed
if (!function_exists('get_count_by_payment_status_viewed')) {
    function get_count_by_payment_status_viewed()
    {
        $order_query = Order::query();
        return  $order_query->where('user_id', Auth::user()->id)->where('payment_status_viewed', 0)->get()->count();
    }
}

// Get Uploaded file
if (!function_exists('get_single_uploaded_file')) {
    function get_single_uploaded_file($file_id)
    {
        $file_query = Upload::query();
        return $file_query->find($file_id);
    }
}

// Get single customer package file
if (!function_exists('get_single_customer_package')) {
    function get_single_customer_package($package_id)
    {
        $customer_package_query = CustomerPackage::query();
        return $customer_package_query->find($package_id);
    }
}

// Get single Seller package file
if (!function_exists('get_single_seller_package')) {
    function get_single_seller_package($package_id)
    {
        $seller_package_query = SellerPackage::query();
        return $seller_package_query->find($package_id);
    }
}

// Get user last wallet recharge
if (!function_exists('get_user_last_wallet_recharge')) {
    function get_user_last_wallet_recharge()
    {
        $recharge_query = Wallet::query();
        return $recharge_query->where('user_id', Auth::user()->id)->orderBy('id', 'desc')->first();
    }
}

// Get user total Club point
if (!function_exists('get_user_total_club_point')) {
    function get_user_total_club_point()
    {
        $club_point_query = ClubPoint::query();
        return $club_point_query->where('user_id', Auth::user()->id)->where('convert_status', 0)->sum('points');
    }
}

// Get all manual payment methods
if (!function_exists('get_all_manual_payment_methods')) {
    function get_all_manual_payment_methods()
    {
        $manual_payment_methods_query = ManualPaymentMethod::query();
        return $manual_payment_methods_query->get();
    }
}

// Get all blog category
if (!function_exists('get_all_blog_categories')) {
    function get_all_blog_categories()
    {
        $blog_category_query = BlogCategory::query();
        return  $blog_category_query->get();
    }
}

// Get all Pickup Points
if (!function_exists('get_all_pickup_points')) {
    function get_all_pickup_points()
    {
        $pickup_points_query = PickupPoint::query();
        return  $pickup_points_query->isActive()->get();
    }
}

// get Shop by user id
if (!function_exists('get_shop_by_user_id')) {
    function get_shop_by_user_id($user_id)
    {
        $shop_query = Shop::query();
        return $shop_query->where('user_id', $user_id)->first();
    }
}

// get Coupons
if (!function_exists('get_coupons')) {
    function get_coupons($user_id = null, $paginate = null)
    {
        $coupon_query = Coupon::query();
        $coupon_query = $coupon_query->where('start_date', '<=', strtotime(date('d-m-Y')))->where('end_date', '>=', strtotime(date('d-m-Y')));
        if ($user_id) {
            $coupon_query = $coupon_query->where('user_id', $user_id);
        }
        if ($paginate) {
            return $coupon_query->paginate($paginate);
        }
        return $coupon_query->get();
    }
}

// get non-viewed Conversations
if (!function_exists('get_non_viewed_conversations')) {
    function get_non_viewed_conversations()
    {
        $Conversation_query = Conversation::query();
        return $Conversation_query->where('sender_id', Auth::user()->id)->where('sender_viewed', 0)->get();
    }
}

if (!function_exists('get_affiliate_options_map')) {
    function get_affiliate_options_map(): array
    {
        if (!app()->bound('kirb_affiliate_options_map')) {
            app()->scoped('kirb_affiliate_options_map', function () {
                return Cache::remember('affiliate_options_map_v1', 3600, function () {
                    $map = [];
                    foreach (AffiliateOption::all() as $option) {
                        $map[$option->type] = [
                            'status' => (int) $option->status,
                            'percentage' => $option->percentage,
                            'details' => $option->details,
                        ];
                    }
                    return $map;
                });
            });
        }
        return app('kirb_affiliate_options_map');
    }
}

// get affliate option status
if (!function_exists('get_affliate_option_status')) {
    function get_affliate_option_status($status = false)
    {
        $map = get_affiliate_options_map();
        if (
            !empty($map['product_sharing']['status']) ||
            !empty($map['category_wise_affiliate']['status'])
        ) {
            $status = true;
        }
        return $status;
    }
}

// get affliate option purchase status
if (!function_exists('get_affliate_purchase_option_status')) {
    function get_affliate_purchase_option_status($status = false)
    {
        $map = get_affiliate_options_map();
        if (!empty($map['user_registration_first_purchase']['status'])) {
            $status = true;
        }
        return $status;
    }
}

// get affliate config
if (!function_exists('get_Affiliate_onfig_value')) {
    function get_Affiliate_onfig_value()
    {
        return AffiliateConfig::where('type', 'verification_form')->first()->value;
    }
}

// Welcome Coupon add for user
if (!function_exists('offerUserWelcomeCoupon')) {
    function offerUserWelcomeCoupon()
    {
        $coupon = Coupon::where('type', 'welcome_base')->where('status', 1)->first();
        if ($coupon) {

            $couponDetails = json_decode($coupon->details);

            $user_coupon                = new UserCoupon();
            $user_coupon->user_id       = auth()->user()->id;
            $user_coupon->coupon_id     = $coupon->id;
            $user_coupon->coupon_code   = $coupon->code;
            $user_coupon->min_buy       = $couponDetails->min_buy;
            $user_coupon->validation_days = $couponDetails->validation_days;
            $user_coupon->discount      = $coupon->discount;
            $user_coupon->discount_type = $coupon->discount_type;
            $user_coupon->expiry_date   = strtotime(date('d-m-Y H:i:s') . ' +' . $couponDetails->validation_days . 'days');
            $user_coupon->save();
        }
    }
}

// get User Welcome Coupon
if (!function_exists('ifUserHasWelcomeCouponAndNotUsed')) {
    function ifUserHasWelcomeCouponAndNotUsed()
    {
        $user = auth()->user();
        $userCoupon = $user->userCoupon;
        if($userCoupon){
            if($userCoupon->expiry_date >=strtotime(date('d-m-Y H:i:s'))){
                $couponUse = $userCoupon->coupon->couponUsages->where('user_id',$user->id)->first();
                if(!$couponUse){
                    return $userCoupon;
                }
            }
        }

        return false;
    }
}

// get dev mail
if (!function_exists('get_dev_mail')) {
    function get_dev_mail()
    {
        return null;
    }
}


// Get Thumbnail Image
if (!function_exists('get_image')) {
    /**
     * Resolve an Upload model to a public URL, falling back to the placeholder when a local file is missing.
     */
    function get_image($image)
    {
        $placeholder = static_asset('assets/img/placeholder.jpg');
        if ($image == null) {
            return $placeholder;
        }
        if ($image->external_link != null) {
            return $image->external_link;
        }
        if (config('filesystems.default', 'local') === 'local') {
            if (empty($image->file_name)) {
                return $placeholder;
            }
            $fileName = $image->file_name;
            $exists = Cache::remember('upload_exists_' . md5($fileName), 300, function () use ($fileName) {
                return file_exists(public_path($fileName));
            });
            if (!$exists) {
                return $placeholder;
            }
        }

        return my_asset($image->file_name);
    }
}

// Get POS user cart
if (!function_exists('get_pos_user_cart')) {
    function get_pos_user_cart($sessionUserID = null, $sessionTemUserId = null)
    {
        $cart               = [];
        $authUser           = auth()->user();
        $owner_id           = in_array($authUser->user_type, ['admin','staff']) ? User::where('user_type', 'admin')->first()->id : $authUser->id;

        if ($sessionUserID == null) {
            $sessionUserID = Session::has('pos.user_id') ? Session::get('pos.user_id') : null;
        }
        if ($sessionTemUserId == null) {
            $sessionTemUserId = Session::has('pos.temp_user_id') ? Session::get('pos.temp_user_id') : null;
        }

        $cart = Cart::where('owner_id', $owner_id)->where('user_id', $sessionUserID)->where('temp_user_id', $sessionTemUserId)->get();
        return $cart;
    }
}

if (!function_exists('number_format_short')) {
    function number_format_short($n, $precision = 1)
    {
        if ($n < 900) {
            // 0 - 900
            $n_format = number_format($n, $precision);
            $suffix = '';
        } else if ($n < 900000) {
            // 0.9k-850k
            $n_format = number_format($n / 1000, $precision);
            $suffix = 'K';
        } else if ($n < 900000000) {
            // 0.9m-850m
            $n_format = number_format($n / 1000000, $precision);
            $suffix = 'M';
        } else if ($n < 900000000000) {
            // 0.9b-850b
            $n_format = number_format($n / 1000000000, $precision);
            $suffix = 'B';
        } else {
            // 0.9t+
            $n_format = number_format($n / 1000000000000, $precision);
            $suffix = 'T';
        }

        // Remove unecessary zeroes after decimal. "1.0" -> "1"; "1.00" -> "1"
        // Intentionally does not affect partials, eg "1.50" -> "1.50"
        if ($precision > 0) {
            $dotzero = '.' . str_repeat('0', $precision);
            $n_format = str_replace($dotzero, '', $n_format);
        }

        return $n_format . $suffix;
    }
}

if (!function_exists('timezones')) {
    function timezones()
    {
        return array(
            '(GMT-12:00) International Date Line West' => 'Pacific/Kwajalein',
            '(GMT-11:00) Midway Island' => 'Pacific/Midway',
            '(GMT-11:00) Samoa' => 'Pacific/Apia',
            '(GMT-10:00) Hawaii' => 'Pacific/Honolulu',
            '(GMT-09:00) Alaska' => 'America/Anchorage',
            '(GMT-08:00) Pacific Time (US & Canada)' => 'America/Los_Angeles',
            '(GMT-08:00) Tijuana' => 'America/Tijuana',
            '(GMT-07:00) Arizona' => 'America/Phoenix',
            '(GMT-07:00) Mountain Time (US & Canada)' => 'America/Denver',
            '(GMT-07:00) Chihuahua' => 'America/Chihuahua',
            '(GMT-07:00) La Paz' => 'America/Chihuahua',
            '(GMT-07:00) Mazatlan' => 'America/Mazatlan',
            '(GMT-06:00) Central Time (US & Canada)' => 'America/Chicago',
            '(GMT-06:00) Central America' => 'America/Managua',
            '(GMT-06:00) Guadalajara' => 'America/Mexico_City',
            '(GMT-06:00) Mexico City' => 'America/Mexico_City',
            '(GMT-06:00) Monterrey' => 'America/Monterrey',
            '(GMT-06:00) Saskatchewan' => 'America/Regina',
            '(GMT-05:00) Eastern Time (US & Canada)' => 'America/New_York',
            '(GMT-05:00) Indiana (East)' => 'America/Indiana/Indianapolis',
            '(GMT-05:00) Bogota' => 'America/Bogota',
            '(GMT-05:00) Lima' => 'America/Lima',
            '(GMT-05:00) Quito' => 'America/Bogota',
            '(GMT-04:00) Atlantic Time (Canada)' => 'America/Halifax',
            '(GMT-04:00) Caracas' => 'America/Caracas',
            '(GMT-04:00) La Paz' => 'America/La_Paz',
            '(GMT-04:00) Santiago' => 'America/Santiago',
            '(GMT-03:30) Newfoundland' => 'America/St_Johns',
            '(GMT-03:00) Brasilia' => 'America/Sao_Paulo',
            '(GMT-03:00) Buenos Aires' => 'America/Argentina/Buenos_Aires',
            '(GMT-03:00) Georgetown' => 'America/Argentina/Buenos_Aires',
            '(GMT-03:00) Greenland' => 'America/Godthab',
            '(GMT-02:00) Mid-Atlantic' => 'America/Noronha',
            '(GMT-01:00) Azores' => 'Atlantic/Azores',
            '(GMT-01:00) Cape Verde Is.' => 'Atlantic/Cape_Verde',
            '(GMT) Casablanca' => 'Africa/Casablanca',
            '(GMT) Dublin' => 'Europe/London',
            '(GMT) Edinburgh' => 'Europe/London',
            '(GMT) Lisbon' => 'Europe/Lisbon',
            '(GMT) London' => 'Europe/London',
            '(GMT) UTC' => 'UTC',
            '(GMT) Monrovia' => 'Africa/Monrovia',
            '(GMT+01:00) Amsterdam' => 'Europe/Amsterdam',
            '(GMT+01:00) Belgrade' => 'Europe/Belgrade',
            '(GMT+01:00) Berlin' => 'Europe/Berlin',
            '(GMT+01:00) Bern' => 'Europe/Berlin',
            '(GMT+01:00) Bratislava' => 'Europe/Bratislava',
            '(GMT+01:00) Brussels' => 'Europe/Brussels',
            '(GMT+01:00) Budapest' => 'Europe/Budapest',
            '(GMT+01:00) Copenhagen' => 'Europe/Copenhagen',
            '(GMT+01:00) Ljubljana' => 'Europe/Ljubljana',
            '(GMT+01:00) Madrid' => 'Europe/Madrid',
            '(GMT+01:00) Paris' => 'Europe/Paris',
            '(GMT+01:00) Prague' => 'Europe/Prague',
            '(GMT+01:00) Rome' => 'Europe/Rome',
            '(GMT+01:00) Sarajevo' => 'Europe/Sarajevo',
            '(GMT+01:00) Skopje' => 'Europe/Skopje',
            '(GMT+01:00) Stockholm' => 'Europe/Stockholm',
            '(GMT+01:00) Vienna' => 'Europe/Vienna',
            '(GMT+01:00) Warsaw' => 'Europe/Warsaw',
            '(GMT+01:00) West Central Africa' => 'Africa/Lagos',
            '(GMT+01:00) Zagreb' => 'Europe/Zagreb',
            '(GMT+02:00) Athens' => 'Europe/Athens',
            '(GMT+02:00) Bucharest' => 'Europe/Bucharest',
            '(GMT+02:00) Cairo' => 'Africa/Cairo',
            '(GMT+02:00) Harare' => 'Africa/Harare',
            '(GMT+02:00) Helsinki' => 'Europe/Helsinki',
            '(GMT+02:00) Istanbul' => 'Europe/Istanbul',
            '(GMT+02:00) Jerusalem' => 'Asia/Jerusalem',
            '(GMT+02:00) Kyev' => 'Europe/Kiev',
            '(GMT+02:00) Minsk' => 'Europe/Minsk',
            '(GMT+02:00) Pretoria' => 'Africa/Johannesburg',
            '(GMT+02:00) Riga' => 'Europe/Riga',
            '(GMT+02:00) Sofia' => 'Europe/Sofia',
            '(GMT+02:00) Tallinn' => 'Europe/Tallinn',
            '(GMT+02:00) Vilnius' => 'Europe/Vilnius',
            '(GMT+03:00) Baghdad' => 'Asia/Baghdad',
            '(GMT+03:00) Kuwait' => 'Asia/Kuwait',
            '(GMT+03:00) Moscow' => 'Europe/Moscow',
            '(GMT+03:00) Nairobi' => 'Africa/Nairobi',
            '(GMT+03:00) Riyadh' => 'Asia/Riyadh',
            '(GMT+03:00) St. Petersburg' => 'Europe/Moscow',
            '(GMT+03:00) Volgograd' => 'Europe/Volgograd',
            '(GMT+03:30) Tehran' => 'Asia/Tehran',
            '(GMT+04:00) Abu Dhabi' => 'Asia/Muscat',
            '(GMT+04:00) Baku' => 'Asia/Baku',
            '(GMT+04:00) Muscat' => 'Asia/Muscat',
            '(GMT+04:00) Tbilisi' => 'Asia/Tbilisi',
            '(GMT+04:00) Yerevan' => 'Asia/Yerevan',
            '(GMT+04:30) Kabul' => 'Asia/Kabul',
            '(GMT+05:00) Ekaterinburg' => 'Asia/Yekaterinburg',
            '(GMT+05:00) Islamabad' => 'Asia/Karachi',
            '(GMT+05:00) Karachi' => 'Asia/Karachi',
            '(GMT+05:00) Tashkent' => 'Asia/Tashkent',
            '(GMT+05:30) Chennai' => 'Asia/Kolkata',
            '(GMT+05:30) Kolkata' => 'Asia/Kolkata',
            '(GMT+05:30) Mumbai' => 'Asia/Kolkata',
            '(GMT+05:30) New Delhi' => 'Asia/Kolkata',
            '(GMT+05:45) Kathmandu' => 'Asia/Kathmandu',
            '(GMT+06:00) Almaty' => 'Asia/Almaty',
            '(GMT+06:00) Astana' => 'Asia/Dhaka',
            '(GMT+06:00) Dhaka' => 'Asia/Dhaka',
            '(GMT+06:00) Novosibirsk' => 'Asia/Novosibirsk',
            '(GMT+06:00) Sri Jayawardenepura' => 'Asia/Colombo',
            '(GMT+06:30) Rangoon' => 'Asia/Rangoon',
            '(GMT+07:00) Bangkok' => 'Asia/Bangkok',
            '(GMT+07:00) Hanoi' => 'Asia/Bangkok',
            '(GMT+07:00) Jakarta' => 'Asia/Jakarta',
            '(GMT+07:00) Krasnoyarsk' => 'Asia/Krasnoyarsk',
            '(GMT+08:00) Beijing' => 'Asia/Hong_Kong',
            '(GMT+08:00) Chongqing' => 'Asia/Chongqing',
            '(GMT+08:00) Hong Kong' => 'Asia/Hong_Kong',
            '(GMT+08:00) Irkutsk' => 'Asia/Irkutsk',
            '(GMT+08:00) Kuala Lumpur' => 'Asia/Kuala_Lumpur',
            '(GMT+08:00) Perth' => 'Australia/Perth',
            '(GMT+08:00) Singapore' => 'Asia/Singapore',
            '(GMT+08:00) Taipei' => 'Asia/Taipei',
            '(GMT+08:00) Ulaan Bataar' => 'Asia/Irkutsk',
            '(GMT+08:00) Urumqi' => 'Asia/Urumqi',
            '(GMT+09:00) Osaka' => 'Asia/Tokyo',
            '(GMT+09:00) Sapporo' => 'Asia/Tokyo',
            '(GMT+09:00) Seoul' => 'Asia/Seoul',
            '(GMT+09:00) Tokyo' => 'Asia/Tokyo',
            '(GMT+09:00) Yakutsk' => 'Asia/Yakutsk',
            '(GMT+09:30) Adelaide' => 'Australia/Adelaide',
            '(GMT+09:30) Darwin' => 'Australia/Darwin',
            '(GMT+10:00) Brisbane' => 'Australia/Brisbane',
            '(GMT+10:00) Canberra' => 'Australia/Sydney',
            '(GMT+10:00) Guam' => 'Pacific/Guam',
            '(GMT+10:00) Hobart' => 'Australia/Hobart',
            '(GMT+10:00) Melbourne' => 'Australia/Melbourne',
            '(GMT+10:00) Port Moresby' => 'Pacific/Port_Moresby',
            '(GMT+10:00) Sydney' => 'Australia/Sydney',
            '(GMT+10:00) Vladivostok' => 'Asia/Vladivostok',
            '(GMT+11:00) Magadan' => 'Asia/Magadan',
            '(GMT+11:00) New Caledonia' => 'Asia/Magadan',
            '(GMT+11:00) Solomon Is.' => 'Asia/Magadan',
            '(GMT+12:00) Auckland' => 'Pacific/Auckland',
            '(GMT+12:00) Fiji' => 'Pacific/Fiji',
            '(GMT+12:00) Kamchatka' => 'Asia/Kamchatka',
            '(GMT+12:00) Marshall Is.' => 'Pacific/Fiji',
            '(GMT+12:00) Wellington' => 'Pacific/Auckland',
            '(GMT+13:00) Nuku\'alofa' => 'Pacific/Tongatapu'
        );
    }
}

if (!function_exists('schema_has_table_cached')) {
    function schema_has_table_cached(string $table): bool
    {
        $key = 'kirb_schema_table_' . $table;
        if (!app()->bound($key)) {
            app()->scoped($key, function () use ($table) {
                return (bool) Cache::remember("schema_has_table_v1_{$table}", 300, function () use ($table) {
                    return \Illuminate\Support\Facades\Schema::hasTable($table);
                });
            });
        }

        return (bool) app($key);
    }
}

if (!function_exists('kirb_env_key_is_protected')) {
    /** Keys that no settings form may change. The installer writes them directly. */
    function kirb_env_key_is_protected(string $type): bool
    {
        // Same clean-up as kirb_overwrite_env_file, so a disguised name cannot slip through.
        $key = preg_replace('/[^A-Z0-9_]/', '', strtoupper(trim($type)));

        return (bool) preg_match('/^(APP_KEY|APP_ENV|APP_DEBUG|APP_URL|DEMO_MODE|DB_\w+)$/', $key);
    }
}

if (!function_exists('kirb_overwrite_env_file')) {
    /**
     * Safely update or append an environment key in .env without relying on runtime env().
     */
    function kirb_overwrite_env_file(string $type, $val, ?string $envPath = null): void
    {
        $key = preg_replace('/[^A-Z0-9_]/', '', strtoupper(trim($type)));
        if ($key === '') {
            return;
        }

        $path = $envPath ?? base_path('.env');
        if (!file_exists($path)) {
            return;
        }

        $cleanVal = str_replace(["\r", "\n"], '', trim((string) $val));
        $escapedVal = '"' . addcslashes($cleanVal, '"\\') . '"';
        $contents = (string) file_get_contents($path);
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';

        if (preg_match($pattern, $contents) === 1) {
            $updated = preg_replace_callback($pattern, static function () use ($key, $escapedVal) {
                return $key . '=' . $escapedVal;
            }, $contents, 1);
            if ($updated !== null) {
                file_put_contents($path, $updated);
            }
        } else {
            $separator = ($contents === '' || str_ends_with($contents, "\n")) ? '' : "\n";
            file_put_contents($path, $contents . $separator . $key . '=' . $escapedVal . "\n");
        }

        if (app()->configurationIsCached()) {
            \Illuminate\Support\Facades\Artisan::call('config:clear');
        }
    }
}
