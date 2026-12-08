<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class AttributeValue extends Model
{
    protected static function booted()
    {
        $flush = function () {
            Cache::forever('attributes_cache_ver', (int) Cache::get('attributes_cache_ver', 1) + 1);
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function attribute() {
        return $this->belongsTo(Attribute::class);
    }
}
