<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use App;

class Attribute extends Model
{
    protected $with = ['attribute_translations'];

    protected static function booted()
    {
        $flush = function () {
            Cache::forever('attributes_cache_ver', (int) Cache::get('attributes_cache_ver', 1) + 1);
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function getTranslation($field = '', $lang = false){
      $lang = $lang == false ? App::getLocale() : $lang;
      $attribute_translation = $this->attribute_translations->where('lang', $lang)->first();
      return $attribute_translation != null ? $attribute_translation->$field : $this->$field;
    }

    public function attribute_translations(){
      return $this->hasMany(AttributeTranslation::class);
    }

    public function attribute_values() {
        return $this->hasMany(AttributeValue::class);
    }

}
