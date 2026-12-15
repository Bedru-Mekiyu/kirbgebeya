<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Resources\V2\Seller\SellerPackageResource;
use Illuminate\Http\Request;
use App\Models\SellerPackage;
use App\Models\SellerPackagePayment;

class SellerPackageController extends Controller
{
    public function seller_packages_list()
    {
        if (addon_is_activated('seller_subscription')) {
            $seller_packages = SellerPackage::all();
            return SellerPackageResource::collection($seller_packages);
        }

        return $this->failed(translate('Package is not available'));
    }

    public function purchase_free_package(Request $request)
    {
        // The package that is checked for being free must be the one that is granted.
        $seller_package = SellerPackage::findOrFail($request->package_id ?? $request->seller_package_id);

        if ($seller_package->amount != 0) {
            return $this->failed(translate('This package is not free.'));
        }
        if (SellerPackagePayment::hasUsedFreePackage(auth()->user()->id)) {
            return $this->failed(translate('You have already used your free package. Please choose a paid package.'));
        }
        seller_purchase_payment_done(auth()->user()->id, $seller_package->id, 0, 'Free Package', null);

        return $this->success(translate('Package purchasing successful'));
    }

    public function purchase_package_offline(Request $request)
    {
        $seller_package = SellerPackage::findOrFail($request->package_id);

        if (
            auth()->user()->shop->seller_package != null &&
            $seller_package->product_upload_limit < auth()->user()->shop->seller_package->product_upload_limit
        ) {
            return $this->failed(translate('You have more uploaded products than this package limit. You need to remove excessive products to downgrade.'));
        }

        $payment = new SellerPackagePayment;
        $payment->user_id = auth()->user()->id;
        $payment->seller_package_id = $seller_package->id;
        $payment->amount = $seller_package->amount;
        $payment->payment_method = $request->payment_option;
        $payment->payment_details = $request->trx_id;
        $payment->approval = 0;
        $payment->offline_payment = 1;
        $payment->reciept = $request->photo;
        $payment->save();

        return $this->success(translate('Offline payment has been done. Please wait for response.'));
    }
}
