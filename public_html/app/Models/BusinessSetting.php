<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class BusinessSetting extends Model
{
    protected static function booted()
    {
        $flush = function () {
            Cache::forget('business_settings');
            Cache::forget('business_settings_map');
            Cache::forget('system_default_currency');
            if (app()->bound('kirb_settings_map')) {
                app()->forgetInstance('kirb_settings_map');
            }
            if (app()->bound('kirb_default_currency')) {
                app()->forgetInstance('kirb_default_currency');
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }
}
