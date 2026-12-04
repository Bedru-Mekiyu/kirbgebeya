<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Addon extends Model
{
    protected static function booted()
    {
        $flush = function () {
            Cache::forget('addons');
            Cache::forget('addons_map_v1');
            if (app()->bound('kirb_addons_map')) {
                app()->forgetInstance('kirb_addons_map');
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }
}
