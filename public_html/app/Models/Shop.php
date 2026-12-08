<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Shop extends Model
{

  protected $with = ['user'];

  protected static function booted()
  {
      $flush = function () {
          Cache::forget('verified_sellers_id');
          Cache::forever('best_sellers_cache_ver', (int) Cache::get('best_sellers_cache_ver', 1) + 1);
          Cache::forever('search_cache_ver', (int) Cache::get('search_cache_ver', 1) + 1);
          Cache::forever('products_cache_ver', (int) Cache::get('products_cache_ver', 1) + 1);
      };

      static::saved($flush);
      static::deleted($flush);
  }

  public function user()
  {
    return $this->belongsTo(User::class);
  }
  
  public function seller_package(){
    return $this->belongsTo(SellerPackage::class);
  }
  public function followers(){
    return $this->hasMany(FollowSeller::class);
  }
}
