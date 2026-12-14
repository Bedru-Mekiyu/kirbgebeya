<?php

namespace App\Http\Controllers;

use Auth;
use Hash;
use Mail;
use Cache;
use Cookie;
use App\Models\Page;
use App\Models\Shop;
use App\Models\User;
use App\Models\Brand;
use App\Models\Order;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Category;
use App\Models\FlashDeal;
use App\Models\OrderDetail;
use Illuminate\Support\Str;
use App\Models\ProductQuery;
use Illuminate\Http\Request;
use App\Models\AffiliateConfig;
use App\Models\CustomerPackage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Response;
use Illuminate\Auth\Events\PasswordReset;
use App\Mail\SecondEmailVerifyMailManager;
use App\Models\Cart;
use Artisan;
use DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\URL;
use ZipArchive;

class HomeController extends Controller
{
    /**
     * Show the application frontend home.
     *
     * @return \Illuminate\Http\Response
     */
    private function getCachedNewestProducts()
    {
        return Cache::remember('newest_products', 3600, function () {
            return filter_products(Product::with(['thumbnail', 'taxes', 'product_translations'])->latest())->limit(60)->get();
        });
    }

    /**
     * Products for the home page "Recommended For You" grid: best rated, then best selling, then newest.
     * Flushed by Product::booted() whenever a product is saved or deleted.
     */
    private function getCachedRecommendedProducts()
    {
        return Cache::remember('home_recommended_products', 3600, function () {
            return filter_products(Product::with(['thumbnail', 'taxes', 'product_translations']))
                ->orderBy('rating', 'desc')
                ->orderBy('num_of_sale', 'desc')
                ->orderBy('id', 'desc')
                ->limit(60)
                ->get();
        });
    }

    public function index()
    {
        $lang = get_system_language() ? get_system_language()->code : null;
        $featured_categories = Cache::rememberForever('featured_categories_v2', function () {
            return Category::with(['bannerImage', 'childrenCategories'])->where('featured', 1)->where('level', 0)->orderBy('order_level', 'desc')->get();
        });
        $newest_products = $this->getCachedNewestProducts();
        $recommended_products = $this->getCachedRecommendedProducts();
        $sections = get_setting('homepage_select') == 'classic'
            ? $this->withoutRepeatedProducts($newest_products, $recommended_products)
            : ['newest_products' => $newest_products->take(12), 'recommended_products' => $recommended_products];

        return view('frontend.' . get_setting('homepage_select') . '.index', compact('featured_categories', 'lang') + $sections);
    }

    /**
     * Give each product to one home page section only: featured, then the category rows, Best
     * Selling, New Products, and "Recommended For You" last.
     */
    private function withoutRepeatedProducts($newest, $recommended)
    {
        $shown = get_featured_products()->pluck('id')->flip()->all();
        $claim = function ($products, $limit) use (&$shown) {
            $picked = $products->reject(function ($product) use (&$shown) {
                return isset($shown[$product->id]);
            })->take($limit)->values();
            foreach ($picked as $product) {
                $shown[$product->id] = true;
            }
            return $picked;
        };

        // Category rows pick first: they can only use their own products, the rows above can use any.
        $category_products = [];
        foreach (get_category(json_decode(get_setting('home_categories') ?? '[]', true) ?: []) as $category) {
            $category_products[$category->id] = $claim(get_cached_products($category->id, 30), 5);
        }
        $best_selling_products = get_setting('best_selling') == 1
            ? $claim(get_best_selling_products(60), 12)
            : collect();
        $newest_products = $claim($newest, 12);
        $recommended_products = $claim($recommended, 12);

        // If the rows above used up the products, "Recommended For You" takes a few back from the
        // end of the longer rows, so their first (best selling, newest) products stay put.
        while ($recommended->count() >= 6 && $recommended_products->count() < 6) {
            if ($newest_products->count() > 6 && $newest_products->count() >= $best_selling_products->count()) {
                $recommended_products->push($newest_products->pop());
            } elseif ($best_selling_products->count() > 6) {
                $recommended_products->push($best_selling_products->pop());
            } else {
                break;
            }
        }

        return compact('best_selling_products', 'newest_products', 'category_products', 'recommended_products');
    }

    public function load_todays_deal_section()
    {
        $todays_deal_products = Cache::remember('todays_deal_products_v1', 300, function () {
            return filter_products(Product::with(['thumbnail', 'taxes'])->where('todays_deal', '1'))
                ->orderBy('id', 'desc')
                ->limit(12)
                ->get();
        });
        return view('frontend.' . get_setting('homepage_select') . '.partials.todays_deal', compact('todays_deal_products'));
    }

    public function load_newest_product_section()
    {
        $newest_products = $this->getCachedNewestProducts()->take(12);

        return view('frontend.' . get_setting('homepage_select') . '.partials.newest_products_section', compact('newest_products'));
    }

    public function load_featured_section()
    {
        return view('frontend.' . get_setting('homepage_select') . '.partials.featured_products_section');
    }

    public function load_best_selling_section()
    {
        return view('frontend.' . get_setting('homepage_select') . '.partials.best_selling_section');
    }

    public function load_auction_products_section()
    {
        if (!addon_is_activated('auction')) {
            return;
        }
        $lang = get_system_language() ? get_system_language()->code : null;
        return view('auction.frontend.' . get_setting('homepage_select') . '.auction_products_section', compact('lang'));
    }

    public function load_home_categories_section()
    {
        return view('frontend.' . get_setting('homepage_select') . '.partials.home_categories_section');
    }

    public function load_best_sellers_section()
    {
        return view('frontend.' . get_setting('homepage_select') . '.partials.best_sellers_section');
    }

    public function login()
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        if (Route::currentRouteName() == 'seller.login' && get_setting('vendor_system_activation') == 1) {
            return view('auth.' . get_setting('authentication_layout_select') . '.seller_login');
        } else if (Route::currentRouteName() == 'deliveryboy.login' && addon_is_activated('delivery_boy')) {
            return view('auth.' . get_setting('authentication_layout_select') . '.deliveryboy_login');
        }
        return view('auth.' . get_setting('authentication_layout_select') . '.user_login');
    }

    public function registration(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }
        if ($request->has('referral_code') && addon_is_activated('affiliate_system')) {
            try {
                $affiliate_validation_time = AffiliateConfig::where('type', 'validation_time')->first();
                $cookie_minute = 30 * 24;
                if ($affiliate_validation_time) {
                    $cookie_minute = $affiliate_validation_time->value * 60;
                }

                Cookie::queue('referral_code', $request->referral_code, $cookie_minute);
                $referred_by_user = User::where('referral_code', $request->referral_code)->first();
                if ($referred_by_user) {
                    $affiliateController = new AffiliateController;
                    $affiliateController->processAffiliateStats($referred_by_user->id, 1, 0, 0, 0);
                }
            } catch (\Exception $e) {
            }
        }
        return view('auth.' . get_setting('authentication_layout_select') . '.user_registration');
    }

    public function cart_login(Request $request)
    {
        $user = null;
        if ($request->get('phone') != null) {
            $user = User::whereIn('user_type', ['customer', 'seller'])->where('phone', "+{$request['country_code']}{$request['phone']}")->first();
        } elseif ($request->get('email') != null) {
            $user = User::whereIn('user_type', ['customer', 'seller'])->where('email', $request->email)->first();
        }

        if ($user != null) {
            if (Hash::check($request->password, $user->password)) {
                if ($request->has('remember')) {
                    auth()->login($user, true);
                } else {
                    auth()->login($user, false);
                }
            } else {
                flash(translate('Invalid email or password!'))->warning();
            }
        } else {
            flash(translate('Invalid email or password!'))->warning();
        }
        return back();
    }

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        //$this->middleware('auth');
    }

    /**
     * Show the customer/seller dashboard.
     *
     * @return \Illuminate\Http\Response
     */
    /** Drivers have their own page; the account pages here are for customers and sellers. */
    private function driverHome()
    {
        if (delivery_staff_enabled()) {
            return redirect()->route('delivery.index');
        }
        flash(translate('Delivery is switched off at the moment'))->warning();

        return redirect()->route('home');
    }

    public function dashboard()
    {
        if (Auth::user()->user_type == 'seller') {
            return redirect()->route('seller.dashboard');
        } elseif (Auth::user()->user_type == 'customer') {
            $users_cart = Cart::where('user_id', auth()->user()->id)->first();
            if ($users_cart) {
                flash(translate('You had placed your items in the shopping cart. Try to order before the product quantity runs out.'))->warning();
            }
            return view('frontend.user.customer.dashboard');
        } elseif (Auth::user()->user_type == 'delivery_boy') {
            return $this->driverHome();
        } else {
            abort(404);
        }
    }

    public function profile(Request $request)
    {
        if (Auth::user()->user_type == 'seller') {
            return redirect()->route('seller.profile.index');
        } elseif (Auth::user()->user_type == 'delivery_boy') {
            return $this->driverHome();
        } else {
            return view('frontend.user.profile');
        }
    }

    public function userProfileUpdate(Request $request)
    {
        if (config('app.demo_mode') == 'On') {
            flash(translate('Sorry! the action is not permitted in demo '))->error();
            return back();
        }

        $user = Auth::user();
        $user->name = $request->name;
        $user->address = $request->address;
        $user->country = $request->country;
        $user->city = $request->city;
        $user->postal_code = $request->postal_code;
        $user->phone = $request->phone;

        if ($request->new_password != null && ($request->new_password == $request->confirm_password)) {
            $user->password = Hash::make($request->new_password);
        }

        $user->avatar_original = $request->photo;
        $user->save();

        flash(translate('Your Profile has been updated successfully!'))->success();
        return back();
    }

    public function flash_deal_details($slug)
    {
        $today = strtotime(date('Y-m-d H:i:s'));
        $flash_deal = FlashDeal::where('slug', $slug)
            ->where('start_date', "<=", $today)
            ->where('end_date', ">", $today)
            ->first();
        if ($flash_deal != null)
            return view('frontend.flash_deal_details', compact('flash_deal'));
        else {
            abort(404);
        }
    }

    public function trackOrder(Request $request)
    {
        if ($request->has('order_code')) {
            $order = Order::where('code', $request->order_code)->first();
            if ($order != null) {
                return view('frontend.track_order', compact('order'));
            }
        }
        return view('frontend.track_order');
    }

    public function product(Request $request, $slug)
    {
        if (!Auth::check() && !$request->attributes->get('stateless_public_cache', false)) {
            session(['link' => url()->current()]);
        }

        $wholesaleActive = (int) addon_is_activated('wholesale');
        $prodVer = (int) Cache::get('products_cache_ver', 1);
        $productCacheKey = "product_detail_v1_{$prodVer}_{$wholesaleActive}_" . md5((string) $slug);
        $cachedProduct = Cache::remember($productCacheKey, 300, function () use ($slug, $wholesaleActive) {
            $relations = [
                'reviews',
                'brand',
                'stocks',
                'user',
                'user.shop',
                'product_translations',
                'taxes',
                'thumbnail',
                'main_category',
                'main_category.sizeChart',
            ];
            if ($wholesaleActive) {
                $relations[] = 'stocks.wholesalePrices';
            }
            $product = Product::with($relations)
                ->where('auction_product', 0)
                ->where('slug', $slug)
                ->where('approved', 1)
                ->first();

            return $product ?: false;
        });
        $detailedProduct = $cachedProduct instanceof Product ? $cachedProduct : null;

        if ($detailedProduct != null && $detailedProduct->published) {
            if ((get_setting('vendor_system_activation') != 1) && $detailedProduct->added_by == 'seller') {
                abort(404);
            }

            if ($detailedProduct->added_by == 'seller' && ($detailedProduct->user == null || $detailedProduct->user->banned == 1)) {
                abort(404);
            }

            if (!addon_is_activated('wholesale') && $detailedProduct->wholesale_product == 1) {
                abort(404);
            }

            $page = max(1, (int) $request->query('page', 1));
            $queryVer = (int) Cache::get('product_queries_cache_ver', 1);
            $reviewVer = (int) Cache::get('reviews_cache_ver', 1);

            $total_query = Cache::remember("product_total_query_v1_{$queryVer}_{$detailedProduct->id}", 300, function () use ($detailedProduct) {
                return ProductQuery::where('product_id', $detailedProduct->id)->count();
            });

            if (!Auth::check() && $page <= 5) {
                $product_queries = Cache::remember("product_queries_v1_{$queryVer}_{$detailedProduct->id}_p{$page}", 300, function () use ($detailedProduct) {
                    return ProductQuery::with('user')
                        ->where('product_id', $detailedProduct->id)
                        ->whereNotNull('customer_id')
                        ->latest('id')
                        ->paginate(3);
                });
                $product_queries->withPath($request->url());
            } else {
                $product_queries = ProductQuery::with('user')
                    ->where('product_id', $detailedProduct->id)
                    ->where('customer_id', '!=', Auth::id())
                    ->latest('id')
                    ->paginate(3);
            }

            if ($page <= 5) {
                $reviews = Cache::remember("product_reviews_v1_{$reviewVer}_{$detailedProduct->id}_p{$page}", 300, function () use ($detailedProduct) {
                    return $detailedProduct->reviews()->with('user')->paginate(3);
                });
                $reviews->withPath($request->url());
            } else {
                $reviews = $detailedProduct->reviews()->with('user')->paginate(3);
            }

            // Pagination using Ajax
            if (request()->ajax()) {
                if ($request->type == 'query') {
                    return Response::json(View::make('frontend.' . get_setting('homepage_select') . '.partials.product_query_pagination', array('product_queries' => $product_queries))->render());
                }
                if ($request->type == 'review') {
                    return Response::json(View::make('frontend.product_details.reviews', array('reviews' => $reviews))->render());
                }
            }



            // review status
            $review_status = 0;
            if (Auth::check()) {
                $OrderDetail = OrderDetail::with(['order' => function ($q) {
                    $q->where('user_id', Auth::id());
                }])->where('product_id', $detailedProduct->id)->where('delivery_status', 'delivered')->first();
                $review_status = $OrderDetail ? 1 : 0;
            }
            if ($request->has('product_referral_code') && addon_is_activated('affiliate_system')) {
                $affiliate_validation_time = AffiliateConfig::where('type', 'validation_time')->first();
                $cookie_minute = 30 * 24;
                if ($affiliate_validation_time) {
                    $cookie_minute = $affiliate_validation_time->value * 60;
                }
                Cookie::queue('product_referral_code', $request->product_referral_code, $cookie_minute);
                Cookie::queue('referred_product_id', $detailedProduct->id, $cookie_minute);

                $referred_by_user = User::where('referral_code', $request->product_referral_code)->first();
                if ($referred_by_user) {
                    $affiliateController = new AffiliateController;
                    $affiliateController->processAffiliateStats($referred_by_user->id, 1, 0, 0, 0);
                }
            }

            if(get_setting('last_viewed_product_activation') == 1 && Auth::check() && auth()->user()->user_type == 'customer'){
                lastViewedProducts($detailedProduct->id);
            }
            
            return view('frontend.product_details', compact('detailedProduct', 'product_queries', 'total_query', 'reviews', 'review_status'));
        }
        abort(404);
    }

    public function shop($slug)
    {
        if (get_setting('vendor_system_activation') != 1) {
            return redirect()->route('home');
        }
        $shop = Shop::with('user')->where('slug', $slug)->first();
        if ($shop != null) {
            if ($shop->user == null || $shop->user->banned == 1) {
                abort(404);
            }
            if ($shop->verification_status != 0) {
                return view('frontend.seller_shop', compact('shop'));
            } else {
                return view('frontend.seller_shop_without_verification', compact('shop'));
            }
        }
        abort(404);
    }

    public function filter_shop(Request $request, $slug, $type)
    {
        if (get_setting('vendor_system_activation') != 1) {
            return redirect()->route('home');
        }
        $shop  = Shop::where('slug', $slug)->first();
        if ($shop != null && in_array($type, ['all-products', 'top-selling', 'cupons'], true)) {
            if ($shop->user == null || $shop->user->banned == 1) {
                abort(404);
            }
            if ($type == 'all-products') {
                $sort_by = $request->sort_by;
                $min_price = $request->min_price;
                $max_price = $request->max_price;
                $selected_categories = array();
                $brand_id = null;
                $rating = null;

                $conditions = ['user_id' => $shop->user->id, 'published' => 1, 'approved' => 1];

                if ($request->brand != null) {
                    $brand_id = (Brand::where('slug', $request->brand)->first() != null) ? Brand::where('slug', $request->brand)->first()->id : null;
                    $conditions = array_merge($conditions, ['brand_id' => $brand_id]);
                }

                $products = Product::where($conditions);

                if ($request->has('selected_categories')) {
                    $selected_categories = $request->selected_categories;
                    $products->whereIn('category_id', $selected_categories);
                }

                if ($min_price != null && $max_price != null) {
                    $products->where('unit_price', '>=', $min_price)->where('unit_price', '<=', $max_price);
                }

                if ($request->has('rating')) {
                    $rating = $request->rating;
                    $products->where('rating', '>=', $rating);
                }

                switch ($sort_by) {
                    case 'newest':
                        $products->orderBy('created_at', 'desc');
                        break;
                    case 'oldest':
                        $products->orderBy('created_at', 'asc');
                        break;
                    case 'price-asc':
                        $products->orderBy('unit_price', 'asc');
                        break;
                    case 'price-desc':
                        $products->orderBy('unit_price', 'desc');
                        break;
                    default:
                        $products->orderBy('id', 'desc');
                        break;
                }

                $products = $products->paginate(24)->appends(request()->query());

                return view('frontend.seller_shop', compact('shop', 'type', 'products', 'selected_categories', 'min_price', 'max_price', 'brand_id', 'sort_by', 'rating'));
            }

            return view('frontend.seller_shop', compact('shop', 'type'));
        }
        abort(404);
    }

    public function all_categories(Request $request)
    {
        $categories = Cache::remember('all_root_categories_v1', 300, function () {
            return Category::with('childrenCategories')->where('parent_id', 0)->orderBy('order_level', 'desc')->get();
        });

        return view('frontend.all_category', compact('categories'));
    }

    public function all_brands(Request $request)
    {
        $brands = Cache::remember('all_brands_v1', 300, function () {
            return Brand::with('brandLogo')->get();
        });
        return view('frontend.all_brand', compact('brands'));
    }

    public function home_settings(Request $request)
    {
        return view('home_settings.index');
    }

    public function top_10_settings(Request $request)
    {
        foreach (Category::all() as $key => $category) {
            if (is_array($request->top_categories) && in_array($category->id, $request->top_categories)) {
                $category->top = 1;
                $category->save();
            } else {
                $category->top = 0;
                $category->save();
            }
        }

        foreach (Brand::all() as $key => $brand) {
            if (is_array($request->top_brands) && in_array($brand->id, $request->top_brands)) {
                $brand->top = 1;
                $brand->save();
            } else {
                $brand->top = 0;
                $brand->save();
            }
        }

        flash(translate('Top 10 categories and brands have been updated successfully'))->success();
        return redirect()->route('home_settings.index');
    }

    public function variant_price(Request $request)
    {
        $productId = (int) $request->id;
        $product = null;
        if ($productId > 0) {
            $wholesaleActive = (int) addon_is_activated('wholesale');
            $prodVer = (int) Cache::get('products_cache_ver', 1);
            $cachedProduct = Cache::remember("variant_product_v1_{$prodVer}_{$wholesaleActive}_{$productId}", 300, function () use ($productId, $wholesaleActive) {
                $relations = ['stocks', 'taxes'];
                if ($wholesaleActive) {
                    $relations[] = 'stocks.wholesalePrices';
                }
                return Product::with($relations)->find($productId) ?: false;
            });
            $product = $cachedProduct instanceof Product ? $cachedProduct : null;
        }
        if ($product == null) {
            return response()->json([
                'price' => single_price(0),
                'quantity' => 0,
                'digital' => 0,
                'variation' => '',
                'max_limit' => 0,
                'in_stock' => 0,
            ], 404);
        }

        $str = '';
        $quantity = 0;
        $tax = 0;
        $max_limit = 0;
        $reqQty = max(1, (int) $request->input('quantity', 1));

        if ($request->has('color')) {
            $str = $request['color'];
        }

        if (json_decode($product->choice_options) != null) {
            foreach (json_decode($product->choice_options) as $key => $choice) {
                $attrVal = (string) $request->input('attribute_id_' . $choice->attribute_id, '');
                if ($str != null) {
                    $str .= '-' . str_replace(' ', '', $attrVal);
                } else {
                    $str .= str_replace(' ', '', $attrVal);
                }
            }
        }

        $product_stock = $product->stocks->where('variant', $str)->first();

        if ($product_stock != null) {
            $price = $product_stock->price;

            if ($product->wholesale_product) {
                $wholesalePrice = $product_stock->wholesalePrices
                    ->where('min_qty', '<=', $reqQty)
                    ->where('max_qty', '>=', $reqQty)
                    ->first();
                if ($wholesalePrice) {
                    $price = $wholesalePrice->price;
                }
            }

            $quantity = (int) $product_stock->qty;
            $max_limit = (int) $product_stock->qty;
        } else {
            $price = (float) $product->unit_price;
        }

        if ($quantity >= 1 && $product->min_qty <= $quantity) {
            $in_stock = 1;
        } else {
            $in_stock = 0;
        }

        //Product Stock Visibility
        if ($product->stock_visibility_state == 'text') {
            if ($quantity >= 1 && $product->min_qty < $quantity) {
                $quantity = translate('In Stock');
            } else {
                $quantity = translate('Out Of Stock');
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

        // taxes
        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $tax += ($price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $tax += $product_tax->tax;
            }
        }

        $price += $tax;

        return array(
            'price' => single_price($price * $reqQty),
            'quantity' => $quantity,
            'digital' => $product->digital,
            'variation' => $str,
            'max_limit' => $max_limit,
            'in_stock' => $in_stock
        );
    }

    private function getCachedPolicyPage(string $type)
    {
        return Cache::remember("policy_page_{$type}_v1", 600, function () use ($type) {
            return Page::where('type', $type)->first();
        });
    }

    public function sellerpolicy()
    {
        $page = $this->getCachedPolicyPage('seller_policy_page');
        return view("frontend.policies.sellerpolicy", compact('page'));
    }

    public function returnpolicy()
    {
        $page = $this->getCachedPolicyPage('return_policy_page');
        return view("frontend.policies.returnpolicy", compact('page'));
    }

    public function supportpolicy()
    {
        $page = $this->getCachedPolicyPage('support_policy_page');
        return view("frontend.policies.supportpolicy", compact('page'));
    }

    public function terms()
    {
        $page = $this->getCachedPolicyPage('terms_conditions_page');
        return view("frontend.policies.terms", compact('page'));
    }

    public function privacypolicy()
    {
        $page = $this->getCachedPolicyPage('privacy_policy_page');
        return view("frontend.policies.privacypolicy", compact('page'));
    }


    public function get_category_items(Request $request)
    {
        $categoryId = (int) $request->id;
        if ($categoryId <= 0) {
            abort(404);
        }

        $catVer = (int) Cache::get('categories_cache_ver', 1);
        $prodVer = (int) Cache::get('products_cache_ver', 1);
        $theme = (string) get_setting('homepage_select', 'classic');
        $locale = (string) app()->getLocale();
        $cacheKey = "category_elements_v1_{$catVer}_{$prodVer}_{$theme}_{$locale}_{$categoryId}";

        return Cache::remember($cacheKey, 300, function () use ($categoryId, $theme) {
            $categories = Category::with('childrenCategories')->findOrFail($categoryId);

            // Products of this category and all its subcategories, shown as round images in the "All" menu panel
            $category_ids = array_merge([$categories->id], \App\Utility\CategoryUtility::children_ids($categories->id));
            $category_products = filter_products(
                Product::where(function ($q) use ($category_ids) {
                    $q->whereIn('category_id', $category_ids)
                        ->orWhereHas('categories', function ($c) use ($category_ids) {
                            $c->whereIn('categories.id', $category_ids);
                        });
                })
            )->latest()->take(18)->get();

            return view('frontend.' . $theme . '.partials.category_elements', compact('categories', 'category_products'))->render();
        });
    }

    public function premium_package_index()
    {
        $customer_packages = CustomerPackage::all();
        return view('frontend.user.customer_packages_lists', compact('customer_packages'));
    }


    // Ajax call
    public function new_verify(Request $request)
    {
        $request->validate(['email' => 'required|string|email|max:255']);
        $email = $request->email;
        if (isUnique($email) == '0') {
            $response['status'] = 2;
            $response['message'] = translate('Email already exists!');
            return json_encode($response);
        }

        $response = $this->send_email_change_verification_mail($request, $email);
        return json_encode($response);
    }


    // Form request
    public function update_email(Request $request)
    {
        $request->validate(['email' => 'required|string|email|max:255']);
        $email = $request->email;
        if (isUnique($email)) {
            $this->send_email_change_verification_mail($request, $email);
            flash(translate('A verification mail has been sent to the mail you provided us with.'))->success();
            return back();
        }

        flash(translate('Email already exists!'))->warning();
        return back();
    }

    public function send_email_change_verification_mail($request, $email)
    {
        $response['status'] = 0;
        $response['message'] = 'Unknown';

        $verification_code = Str::random(32);

        $array['subject'] = translate('Email Verification');
        $array['from'] = config('mail.from.address');
        $array['content'] = translate('Verify your account');
        $array['link'] = route('email_change.callback') . '?new_email_verificiation_code=' . $verification_code . '&email=' . $email;
        $array['sender'] = Auth::user()->name;
        $array['details'] = translate("Email Second");

        $user = Auth::user();
        $user->new_email_verificiation_code = $verification_code;
        $user->save();

        try {
            Mail::to($email)->queue(new SecondEmailVerifyMailManager($array));

            $response['status'] = 1;
            $response['message'] = translate("Your verification mail has been Sent to your email.");
        } catch (\Exception $e) {
            // return $e->getMessage();
            $response['status'] = 0;
            $response['message'] = $e->getMessage();
        }

        return $response;
    }

    public function email_change_callback(Request $request)
    {
        $request->validate(['new_email_verificiation_code' => 'nullable|string', 'email' => 'nullable|string']);
        $code = trim((string) $request->input('new_email_verificiation_code'));
        $newEmail = trim((string) $request->input('email'));

        if ($code !== '' && filter_var($newEmail, FILTER_VALIDATE_EMAIL) && !User::where('email', $newEmail)->exists()) {
            $user = User::whereNotNull('new_email_verificiation_code')
                ->where('new_email_verificiation_code', '!=', '')
                ->where('new_email_verificiation_code', $code)
                ->first();

            if ($user != null && hash_equals((string) $user->new_email_verificiation_code, $code)) {
                $user->email = $newEmail;
                $user->new_email_verificiation_code = null;
                $user->save();

                auth()->login($user, true);

                flash(translate('Email Changed successfully'))->success();
                if ($user->user_type == 'seller') {
                    return redirect()->route('seller.dashboard');
                }
                return redirect()->route('dashboard');
            }
        }

        flash(translate('Email was not verified. Please resend your mail!'))->error();
        return redirect()->route('dashboard');
    }

    public function reset_password_with_code(Request $request)
    {
        $request->validate(['email' => 'nullable|string', 'code' => 'nullable|string', 'password' => 'nullable|string']);
        $email = trim((string) $request->email);
        $code = trim((string) $request->code);
        $password = (string) $request->password;

        if ($email === '' || $code === '') {
            flash(translate("Verification code mismatch"))->error();
            return view('auth.' . get_setting('authentication_layout_select') . '.reset_password');
        }

        $user = User::where('email', $email)
            ->whereNotNull('verification_code')
            ->where('verification_code', '!=', '')
            ->where('verification_code', $code)
            ->first();

        if ($user != null && hash_equals((string) $user->verification_code, $code)) {
            if (strlen($password) < 6) {
                flash(translate("Password must be at least 6 characters"))->warning();
                return view('auth.' . get_setting('authentication_layout_select') . '.reset_password');
            }
            if ($password === (string) $request->password_confirmation) {
                $user->password = Hash::make($password);
                $user->verification_code = null;
                $user->email_verified_at = date('Y-m-d H:i:s');
                $user->save();
                event(new PasswordReset($user));
                auth()->login($user, true);

                flash(translate('Password updated successfully'))->success();

                if (auth()->user()->user_type == 'admin' || auth()->user()->user_type == 'staff') {
                    return redirect()->route('admin.dashboard');
                }
                return redirect()->route('home');
            } else {
                flash(translate("Password and confirm password didn't match"))->warning();
                return view('auth.' . get_setting('authentication_layout_select') . '.reset_password');
            }
        } else {
            flash(translate("Verification code mismatch"))->error();
            return view('auth.' . get_setting('authentication_layout_select') . '.reset_password');
        }
    }


    public function all_flash_deals()
    {
        $data['all_flash_deals'] = Cache::remember('all_flash_deals_v1', 120, function () {
            $today = strtotime(date('Y-m-d H:i:s'));

            return FlashDeal::where('status', 1)
                ->where('start_date', "<=", $today)
                ->where('end_date', ">", $today)
                ->orderBy('created_at', 'desc')
                ->get();
        });

        return view("frontend.flash_deal.all_flash_deal_list", $data);
    }

    public function todays_deal()
    {
        $todays_deal_products = Cache::rememberForever('todays_deal_products', function () {
            return filter_products(Product::with('thumbnail')->where('todays_deal', '1'))->get();
        });

        return view("frontend.todays_deal", compact('todays_deal_products'));
    }

    public function all_seller(Request $request)
    {
        if (get_setting('vendor_system_activation') != 1) {
            return redirect()->route('home');
        }
        $shops = Shop::whereIn('user_id', verified_sellers_id())
            ->paginate(15);

        return view('frontend.shop_listing', compact('shops'));
    }

    public function all_coupons(Request $request)
    {
        $coupons = Coupon::where('status', 1)->where(function ($query) {
            $query->where('type', 'welcome_base')->orWhere(function ($query) {
                $query->where('type', '!=', 'welcome_base')->where('start_date', '<=', strtotime(date('d-m-Y')))->where('end_date', '>=', strtotime(date('d-m-Y')));
            });
        })->paginate(15);

        return view('frontend.coupons', compact('coupons'));
    }

    public function inhouse_products(Request $request)
    {
        $products = filter_products(Product::where('added_by', 'admin'))
            ->with(['taxes', 'thumbnail', 'stocks', 'product_translations'])
            ->paginate(12)
            ->appends(request()->query());
        return view('frontend.inhouse_products', compact('products'));
    }
}
