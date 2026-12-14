<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Search;
use App\Models\Product;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Color;
use App\Models\Shop;
use App\Models\Attribute;
use App\Models\AttributeCategory;
use App\Utility\CategoryUtility;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SearchController extends Controller
{
    public function index(Request $request, $category_id = null, $brand_id = null)
    {
        $request->validate(['keyword' => 'nullable|string', 'sort_by' => 'nullable|string', 'brand' => 'nullable|string', 'color' => 'nullable|string', 'min_price' => 'nullable|string', 'max_price' => 'nullable|string']);
        $query = $request->keyword;
        $sort_by = $request->sort_by;
        $min_price = $request->min_price;
        $max_price = $request->max_price;
        $seller_id = $request->seller_id;
        $attrVer = (int) Cache::get('attributes_cache_ver', 1);
        $attributes = Cache::remember("search_attributes_v{$attrVer}", 300, fn () => Attribute::with('attribute_values')->get());
        $selected_attribute_values = array();
        $colors = Cache::remember('search_colors_v1', 300, fn () => Color::all());
        $selected_color = null;
        $category = [];
        $categories = [];

        $conditions = [];

        if ($brand_id != null) {
            $conditions = array_merge($conditions, ['brand_id' => $brand_id]);
        } elseif ($request->brand != null) {
            $brandVer = (int) Cache::get('brands_cache_ver', 1);
            $brandSlug = (string) $request->brand;
            $cachedBrandId = Cache::remember("brand_id_by_slug_v{$brandVer}_" . md5($brandSlug), 300, function () use ($brandSlug) {
                return (int) (Brand::where('slug', $brandSlug)->value('id') ?? 0);
            });
            $brand_id = $cachedBrandId > 0 ? $cachedBrandId : null;
            $conditions = array_merge($conditions, ['brand_id' => $brand_id]);
        }

        // if ($seller_id != null) {
        //     $conditions = array_merge($conditions, ['user_id' => Seller::findOrFail($seller_id)->user->id]);
        // }

        $products = Product::where($conditions);

        if ($category_id != null) {
            $catVer = (int) Cache::get('categories_cache_ver', 1);
            $category_ids = CategoryUtility::children_ids($category_id);
            $category_ids[] = $category_id;
            $category = Cache::remember("search_cat_v{$catVer}_{$category_id}", 300, function () use ($category_id) {
                return Category::with('childrenCategories')->find($category_id);
            });

            $products = Product::where($conditions)->where(function ($q) use ($category_ids) {
                $q->whereIn('category_id', $category_ids)
                  ->orWhereHas('product_categories', function ($sub) use ($category_ids) {
                      $sub->whereIn('product_categories.category_id', $category_ids);
                  });
            });

            $attributes = Cache::remember("search_cat_attrs_v{$catVer}_{$attrVer}_{$category_id}", 300, function () use ($category_ids) {
                $attribute_ids = AttributeCategory::whereIn('category_id', $category_ids)->pluck('attribute_id')->toArray();
                return empty($attribute_ids) ? collect() : Attribute::with('attribute_values')->whereIn('id', $attribute_ids)->get();
            });
        } else {
            $categories = Cache::remember('search_root_categories_v1', 300, function () {
                return Category::with('childrenCategories', 'coverImage')->where('level', 0)->orderBy('order_level', 'desc')->get();
            });
            // if ($query != null) {
            //     foreach (explode(' ', trim($query)) as $word) {
            //         $ids = Category::where('name', 'like', '%'.$word.'%')->pluck('id')->toArray();
            //         if (count($ids) > 0) {
            //             foreach ($ids as $id) {
            //                 $category_ids[] = $id;
            //                 array_merge($category_ids, CategoryUtility::children_ids($id));
            //             }
            //         }
            //     }
            //     $attribute_ids = AttributeCategory::whereIn('category_id', $category_ids)->pluck('attribute_id')->toArray();
            //     $attributes = Attribute::whereIn('id', $attribute_ids)->get();
            // }
        }

        if ($min_price != null && $max_price != null) {
            $products->where('unit_price', '>=', $min_price)->where('unit_price', '<=', $max_price);
        }

        if ($query != null && trim((string) $query) !== '') {
            $boundedQuery = mb_substr(trim((string) $query), 0, 100);
            $words = array_slice(array_values(array_filter(explode(' ', $boundedQuery), fn ($w) => $w !== '')), 0, 5);
            $products->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $q->where(function ($sub) use ($word) {
                        $sub->where('name', 'like', '%' . $word . '%')
                            ->orWhere('tags', 'like', '%' . $word . '%')
                            ->orWhereHas('product_translations', function ($tq) use ($word) {
                                $tq->where('name', 'like', '%' . $word . '%');
                            })
                            ->orWhereHas('stocks', function ($sq) use ($word) {
                                $sq->where('sku', 'like', '%' . $word . '%');
                            });
                    });
                }
            });

            $case1 = $boundedQuery . '%';
            $case2 = '%' . $boundedQuery . '%';

            $products->orderByRaw("CASE 
                WHEN name LIKE ? THEN 1 
                WHEN name LIKE ? THEN 2 
                ELSE 3 
                END", [$case1, $case2]);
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

        if ($request->has('color')) {
            $str = '"' . $request->color . '"';
            $products->where('colors', 'like', '%' . $str . '%');
            $selected_color = $request->color;
        }

        if ($request->has('selected_attribute_values') && is_array($request->selected_attribute_values)) {
            $selected_attribute_values = $request->selected_attribute_values;
            $products->where(function ($query) use ($selected_attribute_values) {
                foreach ($selected_attribute_values as $key => $value) {
                    if (!is_scalar($value)) {
                        continue;
                    }
                    $str = '"' . $value . '"';

                    $query->orWhere('choice_options', 'like', '%' . $str . '%');
                }
            });
        }

        $page = max(1, (int) $request->query('page', 1));
        $trimmedQuery = $query !== null ? trim((string) $query) : '';
        $shouldCacheListing = $page <= 5 && mb_strlen($trimmedQuery) <= 64;

        if ($shouldCacheListing) {
            $prodVer = (int) Cache::get('products_cache_ver', 1);
            $searchVer = (int) Cache::get('search_cache_ver', 1);
            $catVer = (int) Cache::get('categories_cache_ver', 1);
            $brandVer = (int) Cache::get('brands_cache_ver', 1);
            $sellerVer = (int) Cache::get('best_sellers_cache_ver', 1);
            $attrValues = is_array($selected_attribute_values) ? array_values(array_filter($selected_attribute_values, 'is_scalar')) : [];
            sort($attrValues);
            $cachePayload = [
                'category_id' => $category_id,
                'brand_id' => $brand_id,
                'min_price' => $min_price,
                'max_price' => $max_price,
                'query' => mb_strtolower($trimmedQuery),
                'sort_by' => (string) $sort_by,
                'color' => (string) $selected_color,
                'attrs' => $attrValues,
                'page' => $page,
                'vendor' => (int) get_setting('vendor_system_activation'),
                'wholesale' => (int) addon_is_activated('wholesale'),
            ];
            $ttl = $trimmedQuery === '' ? 300 : 180;
            $listingCacheKey = "search_listing_v1_{$prodVer}_{$searchVer}_{$catVer}_{$brandVer}_{$sellerVer}_" . md5(json_encode($cachePayload));

            $products = Cache::remember($listingCacheKey, $ttl, function () use ($products) {
                return filter_products($products)->with(['taxes', 'thumbnail', 'stocks', 'product_translations'])->paginate(24);
            });
            $products->withPath($request->url())->appends($request->query());
        } else {
            $products = filter_products($products)->with(['taxes', 'thumbnail', 'stocks', 'product_translations'])->paginate(24)->appends(request()->query());
        }

        return view('frontend.product_listing', compact('products', 'query', 'category', 'categories', 'category_id', 'brand_id', 'sort_by', 'seller_id', 'min_price', 'max_price', 'attributes', 'selected_attribute_values', 'colors', 'selected_color'));
    }

    public function listing(Request $request)
    {
        return $this->index($request);
    }

    public function listingByCategory(Request $request, $category_slug)
    {
        $catVer = (int) Cache::get('categories_cache_ver', 1);
        $categoryId = Cache::remember("category_id_by_slug_v{$catVer}_" . md5((string) $category_slug), 300, function () use ($category_slug) {
            return (int) (Category::where('slug', $category_slug)->value('id') ?? 0);
        });
        if ($categoryId > 0) {
            return $this->index($request, $categoryId);
        }
        abort(404);
    }

    public function listingByBrand(Request $request, $brand_slug)
    {
        $brandVer = (int) Cache::get('brands_cache_ver', 1);
        $brandId = Cache::remember("brand_id_by_slug_v{$brandVer}_" . md5((string) $brand_slug), 300, function () use ($brand_slug) {
            return (int) (Brand::where('slug', $brand_slug)->value('id') ?? 0);
        });
        if ($brandId > 0) {
            return $this->index($request, null, $brandId);
        }
        abort(404);
    }

    //Suggestional Search
    public function ajax_search(Request $request)
    {
        $query = mb_substr(trim((string) $request->search), 0, 100);
        if ($query === '') {
            return '0';
        }

        $theme = (string) get_setting('homepage_select', 'classic');
        $locale = (string) App::getLocale();
        $currency = currency_symbol();
        $searchVer = (int) Cache::get('search_cache_ver', 1);
        $cacheKey = 'ajax_search_v1_' . $searchVer . '_' . $theme . '_' . $locale . '_' . $currency . '_' . md5(mb_strtolower($query));

        return Cache::remember($cacheKey, 300, function () use ($query, $theme) {
            $keywords = array();
            $taggedProducts = Product::select(['tags'])
                ->where('published', 1)
                ->whereNotNull('tags')
                ->where('tags', 'like', '%' . $query . '%')
                ->limit(50)
                ->get();
            foreach ($taggedProducts as $product) {
                foreach (explode(',', (string) $product->tags) as $tag) {
                    if (stripos($tag, $query) !== false) {
                        if (sizeof($keywords) > 5) {
                            break 2;
                        }
                        $lowerTag = strtolower(trim($tag));
                        if ($lowerTag !== '' && !in_array($lowerTag, $keywords, true)) {
                            $keywords[] = $lowerTag;
                        }
                    }
                }
            }

            $products_query = filter_products(Product::query()->with(['thumbnail', 'taxes', 'stocks', 'product_translations']));
            $words = array_slice(array_values(array_filter(explode(' ', $query), fn ($w) => $w !== '')), 0, 5);

            $products_query = $products_query->where('published', 1)
                ->where(function ($q) use ($words) {
                    foreach ($words as $word) {
                        $q->where(function ($sub) use ($word) {
                            $sub->where('name', 'like', '%' . $word . '%')
                                ->orWhere('tags', 'like', '%' . $word . '%')
                                ->orWhereHas('product_translations', function ($tq) use ($word) {
                                    $tq->where('name', 'like', '%' . $word . '%');
                                })
                                ->orWhereHas('stocks', function ($sq) use ($word) {
                                    $sq->where('sku', 'like', '%' . $word . '%');
                                });
                        });
                    }
                });
            $case1 = $query . '%';
            $case2 = '%' . $query . '%';

            $products_query->orderByRaw("CASE 
                WHEN name LIKE ? THEN 1 
                WHEN name LIKE ? THEN 2 
                ELSE 3 
                END", [$case1, $case2]);
            $products = $products_query->limit(3)->get();

            $categories = Category::where('name', 'like', '%' . $query . '%')->limit(3)->get();

            $shops = Shop::whereIn('user_id', verified_sellers_id())->where('name', 'like', '%' . $query . '%')->limit(3)->get();

            if (sizeof($keywords) > 0 || sizeof($categories) > 0 || sizeof($products) > 0 || sizeof($shops) > 0) {
                return view('frontend.' . $theme . '.partials.search_content', compact('products', 'categories', 'keywords', 'shops'))->render();
            }
            return '0';
        });
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $keyword = mb_substr(trim((string) $request->keyword), 0, 191);
        if ($keyword === '') {
            return;
        }

        $updated = Search::where('query', $keyword)->increment('count');
        if ($updated === 0) {
            try {
                $search = new Search;
                $search->query = $keyword;
                $search->count = 1;
                $search->save();
            } catch (\Throwable $e) {
                Search::where('query', $keyword)->increment('count');
            }
        }
    }
}
