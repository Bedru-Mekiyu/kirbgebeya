<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Wishlist extends Model
{
    protected $guarded = [];
    protected $fillable = ['user_id','product_id'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    protected static function booted()
    {
        $flush = function (Wishlist $wishlist) {
            if ($wishlist->user_id) {
                app()->forgetInstance('kirb_user_wishlist_count_' . $wishlist->user_id);
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }
}