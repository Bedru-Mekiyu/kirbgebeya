<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\WalletCollection;
use App\Models\CombinedOrder;
use App\Models\User;
use App\Models\Wallet;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    public function balance()
    {
        $user = User::find(auth()->user()->id);
        $latest = Wallet::where('user_id', auth()->user()->id)->latest()->first();
        return response()->json([
            'balance' => single_price($user->balance),
            'last_recharged' => $latest == null ? "Not Available" : $latest->created_at->diffForHumans(),
        ]);
    }

    public function walletRechargeHistory()
    {
        return new WalletCollection(Wallet::where('user_id', auth()->user()->id)->latest()->paginate(10));
    }

    public function processPayment(Request $request)
    {
        $authUserId = (int) auth()->user()->id;
        $checkoutService = app(CheckoutService::class);
        $orderController = new OrderController;

        try {
            $outcome = DB::transaction(function () use ($request, $authUserId, $checkoutService, $orderController) {
                $response = $orderController->store($request, true);
                $decoded = $response->getData(true);

                if (empty($decoded['result'])) {
                    return ['ok' => false, 'response' => $response];
                }

                $combinedOrder = CombinedOrder::with('orders')->find($decoded['combined_order_id']);
                if (!$combinedOrder || !$checkoutService->debitWalletAtomic($authUserId, (float) $combinedOrder->grand_total)) {
                    throw new \RuntimeException('INSUFFICIENT_WALLET_BALANCE');
                }

                return [
                    'ok' => true,
                    'response' => $response,
                    'combined_order' => $combinedOrder,
                ];
            }, 3);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'INSUFFICIENT_WALLET_BALANCE') {
                return response()->json([
                    'result' => false,
                    'combined_order_id' => 0,
                    'message' => translate('Insufficient wallet balance')
                ]);
            }
            throw $e;
        }

        if (!$outcome['ok']) {
            return $outcome['response'];
        }

        foreach ($outcome['combined_order']->orders as $order) {
            calculateCommissionAffilationClubPoint($order);
        }

        return $outcome['response'];
    }

    public function offline_recharge(Request $request)
    {
        $request->validate(['amount' => 'required|numeric|min:1|max:10000000', 'payment_option' => 'required|string|max:255']);
        $wallet = new Wallet;
        $wallet->user_id = auth()->user()->id;
        $wallet->amount = $request->amount;
        $wallet->payment_method = $request->payment_option;
        $wallet->payment_details = $request->trx_id;
        $wallet->approval = 0;
        $wallet->offline_payment = 1;
        $wallet->reciept = $request->photo;
        $wallet->save();
        return response()->json([
            'result' => true,
            'message' => translate('Offline Recharge has been done. Please wait for response.')
        ]);
    }

}
