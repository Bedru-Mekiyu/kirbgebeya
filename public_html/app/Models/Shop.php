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

  /**
   * Web address for a shop page: the name with anything that is not a letter or digit (any script,
   * so Amharic names stay readable) turned into '-', plus the shop id so two shops with the same
   * name never share an address.
   */
  public static function makeSlug(?string $name, $id): string
  {
      $base = trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', (string) $name), '-');
      $base = mb_substr($base, 0, 150);
      return ($base === '' ? 'shop' : $base) . '-' . $id;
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
