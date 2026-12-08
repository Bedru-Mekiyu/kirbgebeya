<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class ProductQuery extends Model
{
    use HasFactory;

    protected static function booted()
    {
        $flush = function () {
            Cache::forever('product_queries_cache_ver', (int) Cache::get('product_queries_cache_ver', 1) + 1);
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function product(){
        return  $this->belongsTo(Product::class);
      }
  
      public function user(){
         return $this->belongsTo(User::class,'customer_id');
      }
}
