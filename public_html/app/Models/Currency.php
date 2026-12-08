<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Currency extends Model
{
    protected static function booted()
    {
        $flush = function () {
            Cache::forget('active_currencies_by_code_v1');
            Cache::forget('all_currencies_by_code_v1');
            Cache::forget('active_currencies_v1');
            Cache::forget('system_default_currency');
            if (app()->bound('kirb_default_currency')) {
                app()->forgetInstance('kirb_default_currency');
            }
            if (app()->bound('kirb_currencies_by_code')) {
                app()->forgetInstance('kirb_currencies_by_code');
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }
}
