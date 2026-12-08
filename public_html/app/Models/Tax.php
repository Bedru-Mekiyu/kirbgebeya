<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Tax extends Model
{
    protected static function booted()
    {
        $flush = function () {
            Cache::forget('active_taxes_v1');
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function product_taxes() {
        return $this->hasMany(ProductTax::class);
    }
}
