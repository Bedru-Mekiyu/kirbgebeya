<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Resources\V2\Seller\OrderCollection;
use App\Http\Resources\V2\Seller\OrderDetailResource;
use App\Http\Resources\V2\Seller\OrderItemResource;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\OrderService ;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function getOrderList(Request $request)
    {
        $order_query = Order::query();
        if ($request->payment_status != "" || $request->payment_status != null) {
            $order_query->where('payment_status', $request->payment_status);
        }
        if ($request->delivery_status != "" || $request->delivery_status != null) {
            $delivery_status = $request->delivery_status;
            $order_query->whereIn("id", function ($query) use ($delivery_status) {
                $query->select('order_id')
                    ->from('order_details')
                    ->where('delivery_status', $delivery_status);
            });
        }

        $orders = $order_query->where('seller_id', auth()->user()->id)->latest()->paginate(10);
        return new OrderCollection($orders);
    }

    public function getOrderDetails($id)
    {
        $order_detail = Order::where('id', $id)->where('seller_id', auth()->user()->id)->get();
        return  OrderDetailResource::collection($order_detail);
    }

    public function getOrderItems($id)
    {
        $order = Order::select('id', 'seller_id')->where('id', $id)->where('seller_id', auth()->user()->id)->first();
        if (!$order) {
            return response()->json([
                'result' => false,
                'message' => translate('Order not found'),
            ], 404);
        }
        $order_query = OrderDetail::where('order_id', $order->id);

        return  OrderItemResource::collection($order_query->get());
    }

    public function update_delivery_status(Request $request) {
        $order = Order::findOrFail($request->order_id);
        if ($denied = $this->authorizeSellerOwnership($order, 'seller_id', 'This order is not yours')) {
            return $denied;
        }
        $request->validate(['status' => 'required|in:' . implode(',', Order::DELIVERY_STATUSES)]);
        if (!Order::sellersManageOrders()) {
            return $this->failed(translate('This order is managed by the store admin'));
        }
        $result = (new OrderService)->handle_delivery_status($request);
        if ($result instanceof \Illuminate\Http\JsonResponse) {
            return $result;
        }
        return $this->success(translate('Delivery status has been changed successfully'));
    }

    public function update_payment_status(Request $request) {
        $order = Order::findOrFail($request->order_id);
        if ($denied = $this->authorizeSellerOwnership($order, 'seller_id', 'This order is not yours')) {
            return $denied;
        }
        $request->validate(['status' => 'required|in:paid,unpaid']);
        if (!$order->sellerMayChangePayment()) {
            return $this->failed(translate('The payment status of this order cannot be changed'));
        }
        (new OrderService)->handle_payment_status($request);
        return $this->success(translate('Payment status has been changed successfully'));
    }
}
