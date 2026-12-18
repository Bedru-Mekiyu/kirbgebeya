<?php

namespace App\Models;

use App;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Product extends Model
{

    protected $guarded = ['choice_attributes'];

    protected $with = ['product_translations', 'taxes', 'thumbnail'];

    protected static function booted()
    {
        $flush = function (Product $product) {
            app()->forgetInstance('kirb_single_product_' . $product->id);
            Cache::forget('featured_products');
            Cache::forget('newest_products');
            Cache::forget('home_recommended_products');
            Cache::forget('todays_deal_products_v1');
            Cache::forget('best_selling_products_v1_20');
            Cache::forget('auction_products_v1_6');
            Cache::forever('products_cache_ver', (int) Cache::get('products_cache_ver', 1) + 1);
            Cache::forever('search_cache_ver', (int) Cache::get('search_cache_ver', 1) + 1);
            if ($product->category_id) {
                Cache::forget('products-category-' . $product->category_id);
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function getTranslation($field = '', $lang = false)
    {
        $lang = $lang == false ? App::getLocale() : $lang;
        $product_translations = $this->product_translations->where('lang', $lang)->first();
        $text = $product_translations != null ? $product_translations->$field : $this->$field;

        // sellers and customers write it, and pages and the app show it as HTML
        return $field === 'description' ? \App\Utility\RichText::clean($text) : $text;
    }

    public function product_translations()
    {
        return $this->hasMany(ProductTranslation::class);
    }

    public function main_category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
    
    public function categories()
    {
        return $this->belongsToMany(Category::class, 'product_categories');
    }

    public function frequently_bought_products()
    {
        return $this->hasMany(FrequentlyBoughtProduct::class);
    }

    public function product_categories()
    {
        return $this->hasMany(ProductCategory::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function orderDetails()
    {
        return $this->hasMany(OrderDetail::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class)->where('status', 1);
    }

    public function product_queries()
    {
        return $this->hasMany(ProductQuery::class);
    }

    public function wishlists()
    {
        return $this->hasMany(Wishlist::class);
    }

    public function stocks()
    {
        return $this->hasMany(ProductStock::class);
    }

    public function taxes()
    {
        return $this->hasMany(ProductTax::class);
    }

    public function flash_deal_product()
    {
        return $this->hasOne(FlashDealProduct::class);
    }

    public function bids()
    {
        return $this->hasMany(AuctionProductBid::class);
    }

    public function thumbnail()
    {
        return $this->belongsTo(Upload::class, 'thumbnail_img');
    }

    public function scopePhysical($query)
    {
        return $query->where('digital', 0);
    }

    public function scopeDigital($query)
    {
        return $query->where('digital', 1);
    }

    public function carts()
    {
        return $this->hasMany(Cart::class);
    }
    
    public function scopeIsApprovedPublished($query)
    {
        return $query->where('approved', '1')->where('published', 1);
    }

    /** Same rule as the product page: approved, published, and not from a suspended seller. */
    public function canBeShown(): bool
    {
        return $this->approved && $this->isOffered();
    }

    /**
     * Whether it may go into a cart and an order: what the shop lists, see filter_products().
     * The auction pages list without approval, so the winner of an auction may buy without it too.
     */
    public function canBeBought(): bool
    {
        return ($this->approved || $this->auction_product) && $this->isOffered()
            && ($this->added_by === 'admin' || (int) optional($this->user->shop)->verification_status === 1);
    }

    private function isOffered(): bool
    {
        if (!$this->published || ($this->wholesale_product && !addon_is_activated('wholesale'))) {
            return false;
        }

        return $this->added_by === 'admin'
            || (get_setting('vendor_system_activation') == 1 && $this->user && !$this->user->banned);
    }

    public function last_viewed_products()
    {
        return $this->hasMany(LastViewedProduct::class);
    }
}
