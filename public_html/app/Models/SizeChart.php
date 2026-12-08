<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SizeChart extends Model
{
    protected $guarded = [];

    protected static function booted()
    {
        $flush = function () {
            Cache::forever('products_cache_ver', (int) Cache::get('products_cache_ver', 1) + 1);
        };

        static::saved($flush);
        static::deleted($flush);
    }
    
    public function sizeChartDetails()
    {
        return $this->hasMany(SizeChartDetail::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
