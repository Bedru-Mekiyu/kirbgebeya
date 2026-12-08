<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use App;

class Brand extends Model
{

    protected $with = ['brand_translations'];
    protected $fillable = ['name', 'logo', 'slug', 'meta_title', 'meta_description'];

    protected static function booted()
    {
        $flush = function () {
            Cache::forget('all_brands_v1');
            Cache::forever('brands_cache_ver', (int) Cache::get('brands_cache_ver', 1) + 1);
            Cache::forever('products_cache_ver', (int) Cache::get('products_cache_ver', 1) + 1);
            Cache::forever('search_cache_ver', (int) Cache::get('search_cache_ver', 1) + 1);
        };

        static::saved($flush);
        static::deleted($flush);
    }
    
    public function getTranslation($field = '', $lang = false)
    {
        $lang = $lang == false ? App::getLocale() : $lang;
        $brand_translation = $this->brand_translations->where('lang', $lang)->first();
        return $brand_translation != null ? $brand_translation->$field : $this->$field;
    }

    public function brand_translations()
    {
        return $this->hasMany(BrandTranslation::class);
    }

    public function brandLogo()
    {
        return $this->belongsTo(Upload::class, 'logo');
    }
}
