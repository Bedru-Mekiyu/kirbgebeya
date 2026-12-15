<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerPackagePayment extends Model
{
    public function user(){
    	return $this->belongsTo(User::class);
    }

    public function seller_package(){
    	return $this->belongsTo(SellerPackage::class);
    }

    /** A free package is a one-time starter offer: has this seller already taken one? */
    public static function hasUsedFreePackage($userId): bool
    {
        return static::where('user_id', $userId)
            ->whereHas('seller_package', fn ($q) => $q->where('amount', 0))
            ->exists();
    }
}
