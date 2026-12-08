<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class ProductStock extends Model
{
    protected $fillable = ['product_id', 'variant', 'sku', 'price', 'qty', 'image'];

    protected static function booted()
    {
        $flush = function () {
            Cache::forever('products_cache_ver', (int) Cache::get('products_cache_ver', 1) + 1);
            Cache::forever('search_cache_ver', (int) Cache::get('search_cache_ver', 1) + 1);
        };

        static::saved($flush);
        static::deleted($flush);
    }
    //
    public function product(){
    	return $this->belongsTo(Product::class);
    }

    public function wholesalePrices() {
        return $this->hasMany(WholesalePrice::class);
    }
}
