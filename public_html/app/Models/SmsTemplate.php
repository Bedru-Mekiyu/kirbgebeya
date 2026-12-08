<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SmsTemplate extends Model
{
    protected $guarded = [];

    protected static function booted()
    {
        $flush = function () {
            Cache::forget('sms_template_order_placement_active');
        };

        static::saved($flush);
        static::deleted($flush);
    }
}
