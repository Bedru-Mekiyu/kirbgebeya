<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Review extends Model
{
  protected static function booted()
  {
      $flush = function () {
          Cache::forever('reviews_cache_ver', (int) Cache::get('reviews_cache_ver', 1) + 1);
          Cache::forever('products_cache_ver', (int) Cache::get('products_cache_ver', 1) + 1);
      };

      static::saved($flush);
      static::deleted($flush);
  }

  public function user(){
    return $this->belongsTo(User::class);
  }

  public function product(){
    return $this->belongsTo(Product::class);
  }
}
