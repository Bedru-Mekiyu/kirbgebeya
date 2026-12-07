<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Upload;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\OrderDetail;
use File;

class DigitalProductController extends Controller
{
    public function download(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $user = auth()->user();
        $hasPaidPurchase = OrderDetail::where('product_id', $product->id)
            ->whereHas('order', function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->where('payment_status', 'paid');
            })
            ->exists();

        if (in_array($user->user_type, ['admin', 'staff'], true) || (int) $user->id === (int) $product->user_id || $hasPaidPurchase) {
            $upload = Upload::findOrFail($product->file_name);
            if (config('filesystems.default') == "s3") {
                return \Storage::disk('s3')->download($upload->file_name, $upload->file_original_name . "." . $upload->extension);
            } else {
                if (file_exists(base_path('public/' . $upload->file_name))) {
                    $file = public_path() . "/$upload->file_name";
                    return response()->download($file, config('app.name') . "_" . $upload->file_original_name . "." . $upload->extension);
                }
            }
        }

        return response()->json([
            'result' => false,
            'message' => translate('Unauthorized action.'),
        ], 403);
    }
}
