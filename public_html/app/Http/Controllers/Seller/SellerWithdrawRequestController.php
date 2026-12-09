<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use App\Notifications\PayoutNotification;
use App\Models\SellerWithdrawRequest;
use App\Models\User;
use Auth;

class SellerWithdrawRequestController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $seller_withdraw_requests = SellerWithdrawRequest::where('user_id', Auth::user()->id)->latest()->paginate(9);
        return view('seller.money_withdraw_requests.index', compact('seller_withdraw_requests'));
    }


    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        // The form's min/max are browser hints only; enforce them here. Pending requests already
        // count against the balance, so several requests can't add up to more than is owed.
        $shop      = Auth::user()->shop;
        $pending   = (float) SellerWithdrawRequest::where('user_id', Auth::id())->where('status', '0')->sum('amount');
        $available = max(0, (float) $shop->admin_to_pay - $pending);
        $minimum   = (float) get_setting('minimum_seller_amount_withdraw', 0);
        $amount    = $request->amount;

        if (!is_numeric($amount) || (float) $amount <= 0) {
            flash(translate('Enter an amount greater than zero.'))->error();
            return back();
        }
        if ((float) $amount < $minimum) {
            flash(translate('The minimum withdrawal is') . ' ' . single_price($minimum) . '.')->error();
            return back();
        }
        if ((float) $amount > $available) {
            flash(translate('You can withdraw up to') . ' ' . single_price($available) . '.')->error();
            return back();
        }
        $request->validate(['message' => 'nullable|string|max:1000']);

        $seller_withdraw_request = new SellerWithdrawRequest;
        $seller_withdraw_request->user_id = Auth::user()->id;
        $seller_withdraw_request->amount = $request->amount;
        $seller_withdraw_request->message = $request->message;
        $seller_withdraw_request->status = '0';
        $seller_withdraw_request->viewed = '0';
        if ($seller_withdraw_request->save()) {

            $users = User::findMany([auth()->user()->id, User::where('user_type', 'admin')->first()->id]);
            Notification::send($users, new PayoutNotification(Auth::user(), $request->amount, 'pending'));

            flash(translate('Request has been sent successfully'))->success();
            return redirect()->route('seller.money_withdraw_requests.index');
        }
        else{
            flash(translate('Something went wrong'))->error();
            return back();
        }
    }
}
