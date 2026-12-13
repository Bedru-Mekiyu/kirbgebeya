<?php

namespace App\Http\Controllers\Api\V2;

use Illuminate\Support\Facades\DB;
use App\Models\ClubPoint;
use App\Http\Resources\V2\RefundRequestCollection;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;

class RefundRequestController extends Controller
{

    public function get_list()
    {
        $refunds = RefundRequest::where('user_id', auth()->user()->id)->latest()->paginate(10);

        return new RefundRequestCollection($refunds);
    }

    public function send(Request $request)
    {
        $order_detail = OrderDetail::with('order')->where('id', $request->id)->first();
        if (!$order_detail || !$order_detail->order) {
            return response()->json([
                'success' => false,
                'message' => translate('Order detail not found')
            ], 404);
        }
        if ((int) $order_detail->order->user_id !== (int) auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => translate('Unauthorized')
            ], 403);
        }
        // The row lock stops two quick submits from both getting through.
        $sent = DB::transaction(function () use ($request, $order_detail) {
            if (!OrderDetail::where('id', $order_detail->id)->lockForUpdate()->firstOrFail()->canRequestRefund()) {
                return false;
            }

            $refund = new RefundRequest;
            $refund->user_id = auth()->user()->id;
            $refund->order_id = $order_detail->order_id;
            $refund->order_detail_id = $order_detail->id;
            $refund->seller_id = $order_detail->seller_id;
            $refund->seller_approval = 0;
            $refund->reason = $request->reason;
            $refund->admin_approval = 0;
            $refund->admin_seen = 0;
            $refund->refund_amount = $order_detail->price + $order_detail->tax;
            $refund->refund_status = 0;
            $refund->save();

            return true;
        });

        if (!$sent) {
            return response()->json([
                'success' => false,
                'message' => translate('A refund cannot be requested for this item.')
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => translate('Request Sent')
        ]);


    }
}
