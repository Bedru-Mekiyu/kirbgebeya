<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use App;

class Category extends Model
{
    protected $with = ['category_translations'];

    protected static function booted()
    {
        $flush = function () {
            Cache::forget('level_zero_categories_v1');
            Cache::forget('featured_categories');
            Cache::forget('featured_categories_v2');
            Cache::forget('all_root_categories_v1');
            Cache::forget('search_root_categories_v1');
            Cache::forever('categories_cache_ver', (int) Cache::get('categories_cache_ver', 1) + 1);
            Cache::forever('search_cache_ver', (int) Cache::get('search_cache_ver', 1) + 1);
            Cache::forever('products_cache_ver', (int) Cache::get('products_cache_ver', 1) + 1);
            if (app()->bound('kirb_level_zero_categories')) {
                app()->forgetInstance('kirb_level_zero_categories');
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function getTranslation($field = '', $lang = false){
        $lang = $lang == false ? App::getLocale() : $lang;
        $category_translation = $this->category_translations->where('lang', $lang)->first();
        return $category_translation != null ? $category_translation->$field : $this->$field;
    }

    public function category_translations(){
    	return $this->hasMany(CategoryTranslation::class);
    }

    public function coverImage(){
    	return $this->belongsTo(Upload::class, 'cover_image');
    }

    public function catIcon(){
    	return $this->belongsTo(Upload::class, 'icon');
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_categories');
    }
    
    public function bannerImage(){
    	return $this->belongsTo(Upload::class, 'banner');
    }

    public function classified_products(){
    	return $this->hasMany(CustomerProduct::class);
    }

    public function categories()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function childrenCategories()
    {
        return $this->hasMany(Category::class, 'parent_id')->with('categories');
    }

    public function parentCategory()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function attributes()
    {
        return $this->belongsToMany(Attribute::class);
    }

    public function sizeChart()
    {
        return $this->belongsTo(SizeChart::class, 'id', 'category_id');
    }
}
