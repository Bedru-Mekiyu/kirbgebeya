<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\AffiliateOption;
use App\Models\Order;
use App\Models\AffiliateConfig;
use App\Models\AffiliateUser;
use App\Models\AffiliatePayment;
use App\Models\AffiliateWithdrawRequest;
use App\Models\AffiliateLog;
use App\Models\AffiliateStats;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Category;
use Auth;
use DB;
use Hash;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Cache;

class AffiliateController extends Controller
{
    public function __construct() {
        // Staff Permission Check
        $this->middleware(['permission:affiliate_registration_form_config'])->only('configs');
        $this->middleware(['permission:affiliate_configurations'])->only('index');
        $this->middleware(['permission:view_affiliate_users'])->only('users');
        $this->middleware(['permission:pay_to_affiliate_user'])->only('payment_modal');
        $this->middleware(['permission:affiliate_users_payment_history'])->only('payment_history');
        $this->middleware(['permission:view_all_referral_users'])->only('refferal_users');
        $this->middleware(['permission:view_affiliate_withdraw_requests'])->only('affiliate_withdraw_requests');
        $this->middleware(['permission:accept_affiliate_withdraw_requests'])->only('affiliate_withdraw_modal');
        $this->middleware(['permission:reject_affiliate_withdraw_request'])->only('reject_withdraw_request');
        $this->middleware(['permission:view_affiliate_logs'])->only('affiliate_logs_admin');
    }

    //
    public function index(){
        return view('affiliate.index');
    }

    public function affiliate_option_store(Request $request){
        //dd($request->all());
        $affiliate_option = AffiliateOption::where('type', $request->type)->first();
        if($affiliate_option == null){
            $affiliate_option = new AffiliateOption;
        }
        $affiliate_option->type = $request->type;

        $commision_details = array();
        if ($request->type == 'user_registration_first_purchase') {
            $affiliate_option->percentage = $request->percentage;
        }
        elseif ($request->type == 'product_sharing') {
            $commision_details['commission'] = $request->amount;
            $commision_details['commission_type'] = $request->amount_type;
        }
        elseif ($request->type == 'category_wise_affiliate') {
            foreach(Category::all() as $category) {
                $data['category_id'] = $request['categories_id_'.$category->id];
                $data['commission'] = $request['commison_amounts_'.$category->id];
                $data['commission_type'] = $request['commison_types_'.$category->id];
                array_push($commision_details, $data);
            }
        }
        elseif ($request->type == 'max_affiliate_limit') {
            $affiliate_option->percentage = $request->percentage;
        }
        $affiliate_option->details = json_encode($commision_details);

        if ($request->has('status')) {
            $affiliate_option->status = 1;
            if($request->type == 'product_sharing'){
                $affiliate_option_status_update = AffiliateOption::where('type', 'category_wise_affiliate')->first();
                $affiliate_option_status_update->status = 0;
                $affiliate_option_status_update->save();
            }
            if($request->type == 'category_wise_affiliate'){
                $affiliate_option_status_update = AffiliateOption::where('type', 'product_sharing')->first();
                $affiliate_option_status_update->status = 0;
                $affiliate_option_status_update->save();
            }
        }
        else {
            $affiliate_option->status = 0;
        }
        $affiliate_option->save();
        Cache::forget('affiliate_options_map_v1');
        app()->forgetInstance('kirb_affiliate_options_map');

        flash("This has been updated successfully")->success();
        return back();
    }

    public function configs(){
        return view('affiliate.configs');
    }

    public function config_store(Request $request){
        if($request->type == 'validation_time' || $request->type == 'minimum_affiliate_withdraw_amount') {
            //affiliate validation time
            $affiliate_config = AffiliateConfig::where('type', $request->type)->first();
            if($affiliate_config == null){
                $affiliate_config = new AffiliateConfig;
            }
            $affiliate_config->type = $request->type;
            $affiliate_config->value = $request[$request->type];
            $affiliate_config->save();

            flash("Affiliate Configuration updated successfully")->success();
        } else {

            $form = array();
            $select_types = ['select', 'multi_select', 'radio'];
            $j = 0;
            for ($i=0; $i < count($request->type); $i++) {
                $item['type'] = $request->type[$i];
                $item['label'] = $request->label[$i];
                if(in_array($request->type[$i], $select_types)){
                    $item['options'] = json_encode($request['options_'.$request->option[$j]]);
                    $j++;
                }
                array_push($form, $item);
            }
            $affiliate_config = AffiliateConfig::where('type', 'verification_form')->first();
            $affiliate_config->value = json_encode($form);

            flash("Verification form updated successfully")->success();
        }
        if($affiliate_config->save()){
            return back();
        }
    }

    public function apply_for_affiliate(Request $request){
        if(Auth::check() && AffiliateUser::where('user_id', Auth::user()->id)->first() != null){
            flash(translate("You are already an affiliate user!"))->warning();
            return back();
        }
        return view('affiliate.frontend.apply_for_affiliate');
    }

    public function affiliate_logs_admin()
    {
        $affiliate_logs = AffiliateLog::latest()->paginate(10);
        return view('affiliate.affiliate_logs',compact('affiliate_logs'));
    }

    public function store_affiliate_user(Request $request){
        if (!Auth::check()) {
            $request->validate(['name' => 'required|string|max:255', 'email' => 'required|string|email|max:255', 'password' => 'required|string|min:6']);
        }
        if(!Auth::check()){
            if(User::where('email', $request->email)->first() != null){
                flash(translate('Email already exists!'))->error();
                return back();
            }
            if($request->password == $request->password_confirmation){
                $user = new User;
                $user->name = $request->name;
                $user->email = $request->email;
                $user->user_type = "customer";
                $user->password = Hash::make($request->password);
                $user->save();

                auth()->login($user, false);

                if(get_setting('email_verification') != 1){
                    $user->email_verified_at = date('Y-m-d H:i:s');
                    $user->save();
                }
                else {
                    event(new Registered($user));
                }
            }
            else{
                flash(translate('Sorry! Password did not match.'))->error();
                return back();
            }
        }

        $affiliate_user = Auth::user()->affiliate_user;
        if ($affiliate_user == null) {
            $affiliate_user = new AffiliateUser;
            $affiliate_user->user_id = Auth::user()->id;
        }
        $data = array();
        $i = 0;
        foreach (json_decode(AffiliateConfig::where('type', 'verification_form')->first()->value) as $key => $element) {
            $item = array();
            if ($element->type == 'text') {
                $item['type'] = 'text';
                $item['label'] = $element->label;
                $item['value'] = $request['element_'.$i];
            }
            elseif ($element->type == 'select' || $element->type == 'radio') {
                $item['type'] = 'select';
                $item['label'] = $element->label;
                $item['value'] = $request['element_'.$i];
            }
            elseif ($element->type == 'multi_select') {
                $item['type'] = 'multi_select';
                $item['label'] = $element->label;
                $item['value'] = json_encode($request['element_'.$i]);
            }
            elseif ($element->type == 'file') {
                $item['type'] = 'file';
                $item['label'] = $element->label;
                $item['value'] = $request['element_'.$i]->store('uploads/affiliate_verification_form');
            }
            array_push($data, $item);
            $i++;
        }
        $affiliate_user->informations = json_encode($data);
        if($affiliate_user->save()){
            flash(translate('Your verification request has been submitted successfully!'))->success();
            return redirect()->route('home');
        }

        flash(translate('Sorry! Something went wrong.'))->error();
        return back();
    }

    public function users(){
        $affiliate_users = AffiliateUser::paginate(12);
        return view('affiliate.users', compact('affiliate_users'));
    }

    public function show_verification_request($id){
        $affiliate_user = AffiliateUser::findOrFail($id);
        return view('affiliate.show_verification_request', compact('affiliate_user'));
    }

    public function approve_user($id)
    {
        $affiliate_user = AffiliateUser::findOrFail($id);
        $affiliate_user->status = 1;
        if($affiliate_user->save()){
            flash(translate('Affiliate user has been approved successfully'))->success();
            return redirect()->route('affiliate.users');
        }
        flash(translate('Something went wrong'))->error();
        return back();
    }

    public function reject_user($id)
    {
        $affiliate_user = AffiliateUser::findOrFail($id);
        $affiliate_user->status = 0;
        $affiliate_user->informations = null;
        if($affiliate_user->save()){
            flash(translate('Affiliate user request has been rejected successfully'))->success();
            return redirect()->route('affiliate.users');
        }
        flash(translate('Something went wrong'))->error();
        return back();
    }

    public function updateApproved(Request $request)
    {
        $affiliate_user = AffiliateUser::findOrFail($request->id);
        $affiliate_user->status = $request->status;
        if($affiliate_user->save()){
            return 1;
        }
        return 0;
    }

    public function payment_modal(Request $request)
    {
        $affiliate_user = AffiliateUser::findOrFail($request->id);
        return view('affiliate.payment_modal', compact('affiliate_user'));
    }

    public function payment_store(Request $request){
        if (!is_numeric($request->amount) || (float) $request->amount <= 0 || !$request->payment_method) {
            flash(translate('Enter an amount greater than zero.'))->error();
            return back();
        }

        return DB::transaction(function () use ($request) {
            $affiliate_user = AffiliateUser::whereKey($request->affiliate_user_id)->lockForUpdate()->firstOrFail();
            if ((float) $request->amount > (float) $affiliate_user->balance) {
                flash(translate('The amount is more than this affiliate is owed.'))->error();
                return back();
            }

            $affiliate_payment = new AffiliatePayment;
            $affiliate_payment->affiliate_user_id = $affiliate_user->id;
            $affiliate_payment->amount = $request->amount;
            $affiliate_payment->payment_method = $request->payment_method;
            $affiliate_payment->save();

            $affiliate_user->balance -= $request->amount;
            $affiliate_user->save();

            flash(translate('Payment completed'))->success();
            return back();
        });
    }

    public function payment_history($id){
        $affiliate_user = AffiliateUser::findOrFail(decrypt($id));
        $affiliate_payments = $affiliate_user->affiliate_payments();
        return view('affiliate.payment_history', compact('affiliate_payments', 'affiliate_user'));
    }

    public function user_index(Request $request){
        $affiliate_logs = AffiliateLog::where('referred_by_user', Auth::user()->id)->latest()->paginate(10);

        $query = AffiliateStats::query();
        $query = $query->select(
                        DB::raw('SUM(no_of_click) AS count_click, SUM(no_of_order_item) AS count_item, SUM(no_of_delivered) AS count_delivered,  SUM(no_of_cancel) AS count_cancel')
                );
        if ($request->type == 'Today') {
            $query->whereDate('created_at', Carbon::today());
        } elseif (in_array((string) $request->type, ['7', '30'], true)) {
            $days = (int) $request->type;
            $query->where('created_at', '<=', Carbon::now())
                ->where('created_at', '>=', Carbon::now()->subDays($days));
        }
        $query->where('affiliate_user_id', Auth::user()->id);
        $affliate_stats = $query->first();
        $type = in_array((string) $request->type, ['Today', '7', '30'], true) ? $request->type : null;

//        dd($type);
        return view('affiliate.frontend.index', compact('affiliate_logs', 'affliate_stats', 'type'));
    }

    // payment history for user
    public function user_payment_history(){
        $affiliate_user = Auth::user()->affiliate_user;
        $affiliate_payments = $affiliate_user->affiliate_payments();

        return view('affiliate.frontend.payment_history', compact('affiliate_payments'));
    }

    // withdraw request history for user
    public function user_withdraw_request_history(){
        $affiliate_user = Auth::user()->affiliate_user;
        $affiliate_withdraw_requests = AffiliateWithdrawRequest::where('user_id', Auth::user()->id)->orderBy('id', 'desc')->paginate(10);

        return view('affiliate.frontend.withdraw_request_history', compact('affiliate_withdraw_requests'));
    }

    public function payment_settings(){
        $affiliate_user = Auth::user()->affiliate_user;
        return view('affiliate.frontend.payment_settings', compact('affiliate_user'));
    }

    public function payment_settings_store(Request $request){
        $affiliate_user = Auth::user()->affiliate_user;
        $affiliate_user->paypal_email = $request->paypal_email;
        $affiliate_user->bank_information = $request->bank_information;
        $affiliate_user->save();
        flash(translate('Affiliate payment settings has been updated successfully'))->success();
        return redirect()->route('affiliate.user.index');
    }

    public function processAffiliatePoints(Order $order)
    {
        if (!addon_is_activated('affiliate_system')) {
            return;
        }

        $options = get_affiliate_options_map();
        $order->loadMissing(['user', 'orderDetails.product']);

        $affiliateDeltas = [];
        $logRows = [];
        $now = now();
        $referrersByCode = [];

        $firstPurchaseOpt = $options['user_registration_first_purchase'] ?? null;
        if (!empty($firstPurchaseOpt['status'])) {
            if ($order->user != null && $order->user->referred_by != null && $order->user->orders()->limit(2)->count() === 1) {
                $user = User::with('affiliate_user')->find($order->user->referred_by);
                if ($user != null && $user->affiliate_user != null) {
                    $amount = ((float) ($firstPurchaseOpt['percentage'] ?? 0) * $order->grand_total) / 100;
                    $affiliateUserId = $user->affiliate_user->id;
                    $affiliateDeltas[$affiliateUserId] = ($affiliateDeltas[$affiliateUserId] ?? 0.0) + (float) $amount;
                    $logRows[] = [
                        'user_id' => $order->user_id,
                        'guest_id' => null,
                        'referred_by_user' => $order->user->referred_by,
                        'amount' => $amount,
                        'order_id' => $order->id,
                        'order_detail_id' => null,
                        'affiliate_type' => 'user_registration_first_purchase',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        $productSharingOpt = $options['product_sharing'] ?? null;
        $categoryWiseOpt = $options['category_wise_affiliate'] ?? null;

        if (!empty($productSharingOpt['status'])) {
            $details = !empty($productSharingOpt['details']) ? json_decode($productSharingOpt['details']) : null;
            foreach ($order->orderDetails as $orderDetail) {
                if ($orderDetail->product_referral_code == null) {
                    continue;
                }
                $refCode = $orderDetail->product_referral_code;
                if (!array_key_exists($refCode, $referrersByCode)) {
                    $referrersByCode[$refCode] = User::with('affiliate_user')->where('referral_code', $refCode)->first();
                }
                $referred_by_user = $referrersByCode[$refCode];
                if ($referred_by_user == null || $referred_by_user->affiliate_user == null) {
                    continue;
                }

                $amount = 0;
                if ($details && ($details->commission_type ?? null) == 'amount') {
                    $amount = $details->commission;
                } elseif ($details && ($details->commission_type ?? null) == 'percent') {
                    $amount = ($details->commission * $orderDetail->price) / 100;
                }

                $affiliateUserId = $referred_by_user->affiliate_user->id;
                $affiliateDeltas[$affiliateUserId] = ($affiliateDeltas[$affiliateUserId] ?? 0.0) + (float) $amount;
                $logRows[] = [
                    'user_id' => $order->user_id,
                    'guest_id' => $order->user_id == null ? $order->guest_id : null,
                    'referred_by_user' => $referred_by_user->id,
                    'amount' => $amount,
                    'order_id' => $order->id,
                    'order_detail_id' => $orderDetail->id,
                    'affiliate_type' => 'product_sharing',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        } elseif (!empty($categoryWiseOpt['status'])) {
            $categoryRates = [];
            if (!empty($categoryWiseOpt['details'])) {
                foreach (json_decode($categoryWiseOpt['details']) as $value) {
                    $categoryRates[$value->category_id] = $value;
                }
            }
            foreach ($order->orderDetails as $orderDetail) {
                if ($orderDetail->product_referral_code == null) {
                    continue;
                }
                $refCode = $orderDetail->product_referral_code;
                if (!array_key_exists($refCode, $referrersByCode)) {
                    $referrersByCode[$refCode] = User::with('affiliate_user')->where('referral_code', $refCode)->first();
                }
                $referred_by_user = $referrersByCode[$refCode];
                if ($referred_by_user == null || $referred_by_user->affiliate_user == null) {
                    continue;
                }

                $amount = 0;
                $catId = optional($orderDetail->product)->category_id;
                if ($catId !== null && isset($categoryRates[$catId])) {
                    $rate = $categoryRates[$catId];
                    $amount = ($rate->commission_type ?? null) == 'amount'
                        ? $rate->commission
                        : ($rate->commission * $orderDetail->price) / 100;
                }

                $affiliateUserId = $referred_by_user->affiliate_user->id;
                $affiliateDeltas[$affiliateUserId] = ($affiliateDeltas[$affiliateUserId] ?? 0.0) + (float) $amount;
                $logRows[] = [
                    'user_id' => $order->user_id,
                    'guest_id' => $order->user_id == null ? $order->guest_id : null,
                    'referred_by_user' => $referred_by_user->id,
                    'amount' => $amount,
                    'order_id' => $order->id,
                    'order_detail_id' => $orderDetail->id,
                    'affiliate_type' => 'category_wise_affiliate',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        ksort($affiliateDeltas, SORT_NUMERIC);
        foreach ($affiliateDeltas as $affiliateUserId => $delta) {
            if ($delta != 0.0) {
                AffiliateUser::where('id', $affiliateUserId)->increment('balance', $delta);
            }
        }
        if (!empty($logRows)) {
            AffiliateLog::insert($logRows);
        }
    }

    public function processAffiliateStats($affiliate_user_id, $no_click = 0, $no_item = 0, $no_delivered = 0, $no_cancel = 0)
    {
        $startOfDay = Carbon::today()->startOfDay();
        $endOfDay = Carbon::today()->endOfDay();

        $updated = AffiliateStats::where('affiliate_user_id', $affiliate_user_id)
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->update([
                'no_of_order_item' => DB::raw('no_of_order_item + ' . (int) $no_item),
                'no_of_delivered' => DB::raw('no_of_delivered + ' . (int) $no_delivered),
                'no_of_cancel' => DB::raw('no_of_cancel + ' . (int) $no_cancel),
                'no_of_click' => DB::raw('no_of_click + ' . (int) $no_click),
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            $affiliate_stats = new AffiliateStats;
            $affiliate_stats->no_of_order_item = (int) $no_item;
            $affiliate_stats->no_of_delivered = (int) $no_delivered;
            $affiliate_stats->no_of_cancel = (int) $no_cancel;
            $affiliate_stats->no_of_click = (int) $no_click;
            $affiliate_stats->affiliate_user_id = $affiliate_user_id;
            $affiliate_stats->save();
        }
    }

    public function refferal_users()
    {
        $refferal_users = User::where('referred_by', '!=' , null)->paginate(10);
        return view('affiliate.refferal_users', compact('refferal_users'));
    }

    // Affiliate Withdraw Request
    public function withdraw_request_store(Request $request)
    {
        $minimum_affiliate_withdraw_info = \App\Models\AffiliateConfig::where('type', 'minimum_affiliate_withdraw_amount')->first();
        // A negative amount would add to the balance.
        if(!is_numeric($request->amount) || $request->amount <= 0 || ($minimum_affiliate_withdraw_info !=null  && ($request->amount < $minimum_affiliate_withdraw_info->value)) || ($request->amount > Auth::user()->affiliate_user->balance)){
            flash(translate('Invalid withdraw Amount!'))->error();
            return redirect()->route('affiliate.user.withdraw_request_history');
        }

        $withdraw_request           = new AffiliateWithdrawRequest;
        $withdraw_request->user_id  = Auth::user()->id;
        $withdraw_request->amount   = $request->amount;
        $withdraw_request->status   = 0 ;

        if($withdraw_request->save()){

            $affiliate_user = AffiliateUser::where('user_id',Auth::user()->id)->first();
            $affiliate_user->balance = $affiliate_user->balance - $request->amount;
            $affiliate_user->save();

            flash(translate('New withdraw request created successfully'))->success();
            return redirect()->route('affiliate.user.withdraw_request_history');
        }
        else{
            flash(translate('Something went wrong'))->error();
            return back();
        }
    }

    public function affiliate_withdraw_requests()
    {
        $affiliate_withdraw_requests = AffiliateWithdrawRequest::orderBy('id', 'desc')->paginate(10);
        return view('affiliate.affiliate_withdraw_requests', compact('affiliate_withdraw_requests'));
    }

    public function affiliate_withdraw_modal(Request $request)
    {
        $affiliate_withdraw_request = AffiliateWithdrawRequest::findOrFail($request->id);
        $affiliate_user = AffiliateUser::where('user_id',$affiliate_withdraw_request->user_id)->first();
        return view('affiliate.affiliate_withdraw_modal', compact('affiliate_withdraw_request','affiliate_user'));
    }

    public function withdraw_request_payment_store(Request $request){
        if (!$request->payment_method) {
            flash(translate('Choose a payment method.'))->error();
            return back();
        }

        return DB::transaction(function () use ($request) {
            $withdraw_request = AffiliateWithdrawRequest::whereKey($request->affiliate_withdraw_request_id)->lockForUpdate()->firstOrFail();
            if ((int) $withdraw_request->status !== 0) {
                flash(translate('This withdraw request has already been handled.'))->warning();
                return back();
            }

            // Who is paid, and how much, come from the request itself, not from the form.
            $affiliate_payment = new AffiliatePayment;
            $affiliate_payment->affiliate_user_id = AffiliateUser::where('user_id', $withdraw_request->user_id)->firstOrFail()->id;
            $affiliate_payment->amount = $withdraw_request->amount;
            $affiliate_payment->payment_method = $request->payment_method;
            $affiliate_payment->save();

            $withdraw_request->status = 1;
            $withdraw_request->save();

            flash(translate('Payment completed'))->success();
            return back();
        });
    }

    public function reject_withdraw_request($id)
    {
        $affiliate_withdraw_request = AffiliateWithdrawRequest::findOrFail($id);
        $affiliate_withdraw_request->status = 2;
        if($affiliate_withdraw_request->save()){

            $affiliate_user = AffiliateUser::where('user_id', $affiliate_withdraw_request->user_id)->first();
            $affiliate_user->balance = $affiliate_user->balance + $affiliate_withdraw_request->amount;
            $affiliate_user->save();

            flash(translate('Affiliate withdraw request has been rejected successfully'))->success();
            return redirect()->route('affiliate.withdraw_requests');
        }
        flash(translate('Something went wrong'))->error();
        return back();
    }

}
