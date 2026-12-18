<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\ClassifiedProductDetailCollection;
use App\Http\Resources\V2\ClassifiedProductMiniCollection;
use Cache;
use App\Models\Shop;
use App\Models\Color;
use App\Models\Product;
use App\Models\FlashDeal;
use Illuminate\Http\Request;
use App\Utility\SearchUtility;
use App\Utility\CategoryUtility;
use App\Http\Resources\V2\ProductCollection;
use App\Http\Resources\V2\FlashDealCollection;
use App\Http\Resources\V2\ProductMiniCollection;
use App\Http\Resources\V2\ProductDetailCollection;
use App\Http\Resources\V2\DigitalProductDetailCollection;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CustomerProduct;
use App\Http\Resources\V2\Seller\BrandCollection;
class ProductController extends Controller
{
    public function index()
    {
        return new ProductMiniCollection(
            filter_products(Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations']))->latest()->paginate(10)
        );
    }

    private function findProductByIdOrSlug($identifier): ?Product
    {
        if ($identifier === null || $identifier === '') {
            return null;
        }

        $product = Product::where('slug', $identifier)->first()
            ?? (is_numeric($identifier) ? Product::find((int) $identifier) : null);

        return $product && $product->canBeShown() ? $product : null;
    }

    public function show($slug)
    {
        $product = $this->findProductByIdOrSlug($slug);
        if (!$product) {
            return response()->json(['data' => [], 'success' => false, 'status' => 404], 404);
        }

        return new ProductDetailCollection(collect([$product]));
        // if (Product::findOrFail($id)->digital==0) {
        //     return new ProductDetailCollection(Product::where('id', $id)->get());
        // }elseif (Product::findOrFail($id)->digital==1) {
        //     return new DigitalProductDetailCollection(Product::where('id', $id)->get());
        // }
    }

    // public function admin()
    // {
    //     return new ProductCollection(Product::where('added_by', 'admin')->latest()->paginate(10));
    // }

    public function getPrice(Request $request)
    {
        $product = $this->findProductByIdOrSlug($request->slug ?? $request->id);
        if (!$product) {
            return response()->json(['result' => false, 'message' => translate('Product not found')], 404);
        }

        $str = '';
        $tax = 0;
        $quantity = 1;

        if ($request->has('quantity') && $request->quantity != null) {
            $quantity = $request->quantity;
        }

        if ($request->has('color') && $request->color != null) {
            $color = Color::where('code', '#' . $request->color)->first();
            if ($color) {
                $str = $color->name;
            }
        }

        $var_str = str_replace(',', '-', $request->variants);
        $var_str = str_replace(' ', '', $var_str);

        if ($var_str != "") {
            $temp_str = $str == "" ? $var_str : '-' . $var_str;
            $str .= $temp_str;
        }

        $product_stock = $product->stocks->where('variant', $str)->first() ?? $product->stocks->first();
        if (!$product_stock) {
            return response()->json(['result' => false, 'message' => translate('Product variant not found')], 404);
        }
        $price = $product_stock->price;


        if ($product->wholesale_product) {
            $wholesalePrice = $product_stock->wholesalePrices->where('min_qty', '<=', $quantity)->where('max_qty', '>=', $quantity)->first();
            if ($wholesalePrice) {
                $price = $wholesalePrice->price;
            }
        }

        $stock_qty = $product_stock->qty;
        $stock_txt = $product_stock->qty;
        $max_limit = $product_stock->qty;

        if ($stock_qty >= 1 && $product->min_qty <= $stock_qty) {
            $in_stock = 1;
        } else {
            $in_stock = 0;
        }

        //Product Stock Visibility
        if ($product->stock_visibility_state == 'text') {
            if ($stock_qty >= 1 && $product->min_qty < $stock_qty) {
                $stock_txt = translate('In Stock');
            } else {
                $stock_txt = translate('Out Of Stock');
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

        return response()->json(

            [
                'result' => true,
                'data' => [
                    'price' => single_price($price * $quantity),
                    'stock' => $stock_qty,
                    'stock_txt' => $stock_txt,
                    'digital' => $product->digital,
                    'variant' => $str,
                    'variation' => $str,
                    'max_limit' => $max_limit,
                    'in_stock' => $in_stock,
                    'image' => $product_stock->image == null ? "" : uploaded_asset($product_stock->image)
                ]

            ]
        );
    }

    public function seller($id, Request $request)
    {
        $shop = Shop::findOrFail($id);
        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
            ->where('added_by', 'seller')
            ->where('user_id', $shop->user_id);
        if ($request->name != "" || $request->name != null) {
            $products = $products->where('name', 'like', '%' . $request->name . '%');
        }
        return new ProductMiniCollection(filter_products($products)->latest()->paginate(10));
    }

    public function category($id, Request $request)
    {
        $category = Category::where('slug', $id)->first()
            ?? (is_numeric($id) ? Category::find((int) $id) : null);
        if (!$category) {
            return response()->json(['data' => [], 'success' => false, 'status' => 404, 'message' => translate('Category not found')], 404);
        }

        $category_ids = CategoryUtility::children_ids($category->id);
        $category_ids[] = $category->id;

        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
            ->whereIn('category_id', $category_ids)
            ->physical();

        if ($request->name != "" || $request->name != null) {
            $products = $products->where('name', 'like', '%' . $request->name . '%');
        }

        return new ProductMiniCollection(filter_products($products)->latest()->paginate(10));
    }

    public function subCategory($id, Request $request)
    {
        return $this->category($id, $request);
    }

    public function subSubCategory($id, Request $request)
    {
        return $this->category($id, $request);
    }


    public function brand($slug, Request $request)
    {
        $brand = Brand::where('slug', $slug)->first()
            ?? (is_numeric($slug) ? Brand::find((int) $slug) : null);
        if (!$brand) {
            return response()->json(['data' => [], 'success' => false, 'status' => 404, 'message' => translate('Brand not found')], 404);
        }

        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
            ->where('brand_id', $brand->id)
            ->physical();
        if ($request->name != "" || $request->name != null) {
            $products = $products->where('name', 'like', '%' . $request->name . '%');
        }
        return new ProductMiniCollection(filter_products($products)->latest()->paginate(10));
    }

    public function getBrands()
    {
        $brands = Brand::all();

        return BrandCollection::collection($brands);
    }

    public function todaysDeal()
    {
        return Cache::remember('app.todays_deal_v1', 300, function () {
            $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
                ->where('todays_deal', 1)
                ->physical();
            return new ProductMiniCollection(filter_products($products)->limit(20)->latest()->get());
        });
    }

    public function flashDeal()
    {
        return Cache::remember('app.flash_deals', 86400, function () {
            $flash_deals = FlashDeal::where('status', 1)->where('featured', 1)->where('start_date', '<=', strtotime(date('d-m-Y')))->where('end_date', '>=', strtotime(date('d-m-Y')))->get();
            return new FlashDealCollection($flash_deals);
        });
    }

    public function featured()
    {
        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
            ->where('featured', 1)
            ->physical();
        return new ProductMiniCollection(filter_products($products)->latest()->paginate(10));
    }

    public function inhouse()
    {
        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
            ->where('added_by', 'admin');
        return new ProductMiniCollection(filter_products($products)->latest()->paginate(12));
    }

    public function digital()
    {
        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])->digital();
        return new ProductMiniCollection(filter_products($products)->latest()->paginate(10));
    }

    public function bestSeller()
    {
        return Cache::remember('app.best_selling_products_v1', 300, function () {
            $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
                ->orderBy('num_of_sale', 'desc')
                ->physical();
            return new ProductMiniCollection(filter_products($products)->limit(20)->get());
        });
    }

    public function related($slug)
    {
        $product = $this->findProductByIdOrSlug($slug);
        if (!$product) {
            return response()->json(['data' => [], 'success' => false, 'status' => 404, 'message' => translate('Product not found')], 404);
        }
        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->physical();
        return new ProductMiniCollection(filter_products($products)->limit(10)->get());
    }

    public function topFromSeller($slug)
    {
        $product = $this->findProductByIdOrSlug($slug);
        if (!$product) {
            return response()->json(['data' => [], 'success' => false, 'status' => 404, 'message' => translate('Product not found')], 404);
        }
        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations'])
            ->where('user_id', $product->user_id)
            ->orderBy('num_of_sale', 'desc')
            ->physical();
        return new ProductMiniCollection(filter_products($products)->limit(10)->get());
    }


    public function search(Request $request)
    {
        $request->validate(['name' => 'nullable|string', 'categories' => 'nullable|string', 'brands' => 'nullable|string', 'sort_key' => 'nullable|string', 'min' => 'nullable|string', 'max' => 'nullable|string']);
        $category_ids = [];
        $brand_ids = [];

        if ($request->categories != null && $request->categories != "") {
            $category_ids = explode(',', $request->categories);
        }

        if ($request->brands != null && $request->brands != "") {
            $brand_ids = explode(',', $request->brands);
        }

        $sort_by = $request->sort_key;
        $name = $request->name;
        $min = $request->min;
        $max = $request->max;


        $products = Product::with(['thumbnail', 'stocks', 'taxes', 'product_translations']);

        $products->where('published', 1)->physical();

        if (!empty($brand_ids)) {
            $products->whereIn('brand_id', $brand_ids);
        }

        if (!empty($category_ids)) {
            $n_cid = [];
            foreach ($category_ids as $cid) {
                $n_cid = array_merge($n_cid, CategoryUtility::children_ids($cid));
            }

            if (!empty($n_cid)) {
                $category_ids = array_merge($category_ids, $n_cid);
            }

            $products->whereIn('category_id', $category_ids);
        }

        if ($name != null && trim((string) $name) !== '') {
            $words = array_values(array_filter(explode(' ', trim((string) $name)), fn ($w) => $w !== ''));
            $products->where(function ($query) use ($words) {
                foreach ($words as $word) {
                    $query->where(function ($sub) use ($word) {
                        $sub->where('name', 'like', '%' . $word . '%')
                            ->orWhere('tags', 'like', '%' . $word . '%')
                            ->orWhereHas('product_translations', function ($tq) use ($word) {
                                $tq->where('name', 'like', '%' . $word . '%');
                            });
                    });
                }
            });
            $case1 = $name . '%';
            $case2 = '%' . $name . '%';

            $products->orderByRaw("CASE 
                WHEN name LIKE ? THEN 1 
                WHEN name LIKE ? THEN 2 
                ELSE 3 
                END", [$case1, $case2]);
        }

        if ($min != null && $min != "" && is_numeric($min)) {
            $products->where('unit_price', '>=', $min);
        }

        if ($max != null && $max != "" && is_numeric($max)) {
            $products->where('unit_price', '<=', $max);
        }



        switch ($sort_by) {
            case 'price_low_to_high':
                $products->orderBy('unit_price', 'asc');
                break;

            case 'price_high_to_low':
                $products->orderBy('unit_price', 'desc');
                break;

            case 'new_arrival':
                $products->orderBy('created_at', 'desc');
                break;

            case 'popularity':
                $products->orderBy('num_of_sale', 'desc');
                break;

            case 'top_rated':
                $products->orderBy('rating', 'desc');
                break;

            default:
                $products->orderBy('created_at', 'desc');
                break;
        }

        return new ProductMiniCollection(filter_products($products)->paginate(10));
    }

    public function variantPrice(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $str = '';
        $tax = 0;

        if ($request->has('color') && $request->color != "") {
            $str = (string) (optional(Color::where('code', '#' . $request->color)->first())->name ?? '');
        }

        $var_str = str_replace(',', '-', $request->variants);
        $var_str = str_replace(' ', '', $var_str);

        if ($var_str != "") {
            $temp_str = $str == "" ? $var_str : '-' . $var_str;
            $str .= $temp_str;
        }
        return   $this->calc($product, $str, $request, $tax);

        /*
        $product_stock = $product->stocks->where('variant', $str)->first();
        $price = $product_stock->price;
        $stockQuantity = $product_stock->qty;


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

        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $tax += ($price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $tax += $product_tax->tax;
            }
        }
        $price += $tax;

        return response()->json([
            'product_id' => $product->id,
            'variant' => $str,
            'price' => (float)convert_price($price),
            'price_string' => format_price(convert_price($price)),
            'stock' => intval($stockQuantity),
            'image' => $product_stock->image == null ? "" : uploaded_asset($product_stock->image)
        ]);*/
    }

    // public function home()
    // {
    //     return new ProductCollection(Product::inRandomOrder()->physical()->take(50)->get());
    // }
}
