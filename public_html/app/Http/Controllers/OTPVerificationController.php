<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Auth\Events\PasswordReset;
use Auth;
use App\Models\User;
use App\Utility\SmsUtility;
use Hash;

class OTPVerificationController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function verification(Request $request){
        if (Auth::check() && Auth::user()->email_verified_at == null) {
            return view('otp_systems.frontend.auth.'.get_setting('authentication_layout_select').'.user_verification');
        }
        else {
            flash('You have already verified your number')->warning();
            return redirect()->route('home');
        }
    }


    /**
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */

    public function verify_phone(Request $request){
        $user = Auth::user();
        $code = trim((string) $request->verification_code);
        if ($user && !empty($user->verification_code) && $code !== '' && hash_equals((string) $user->verification_code, $code)) {
            $user->email_verified_at = date('Y-m-d H:i:s');
            $user->verification_code = null;
            $user->save();

            flash('Your phone number has been verified successfully')->success();
            return redirect()->route('home');
        }
        else{
            flash('Invalid Code')->error();
            return back();
        }
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */

    public function resend_verificcation_code(Request $request){
        if (!Auth::check()) {
            return redirect()->route('user.login');
        }
        $user = Auth::user();
        $user->verification_code = rand(100000,999999);
        $user->save();
        SmsUtility::phone_number_verification($user);

        return back();
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */


    public function reset_password_with_code(Request $request)
    {
        $request->validate(['country_code' => 'nullable|string', 'phone' => 'nullable|string', 'code' => 'nullable|string', 'password' => 'nullable|string']);
        $phone = "+{$request['country_code']}{$request['phone']}";
        $code = trim((string) $request->code);
        $password = (string) $request->password;

        if ($code === '' || trim((string) $request['phone']) === '') {
            flash("Verification code mismatch")->error();
            return view('otp_systems.frontend.auth.'.get_setting('authentication_layout_select').'.reset_with_phone');
        }

        $user = User::where('phone', $phone)
            ->whereNotNull('verification_code')
            ->where('verification_code', '!=', '')
            ->where('verification_code', $code)
            ->first();

        if ($user != null && hash_equals((string) $user->verification_code, $code)) {
            if (strlen($password) < 6) {
                flash("Password must be at least 6 characters")->warning();
                return view('otp_systems.frontend.auth.'.get_setting('authentication_layout_select').'.reset_with_phone');
            }
            if ($password === (string) $request->password_confirmation) {
                $user->password = Hash::make($password);
                $user->verification_code = null;
                $user->email_verified_at = date('Y-m-d H:i:s');
                $user->save();
                event(new PasswordReset($user));
                auth()->login($user, true);

                if (auth()->user()->user_type == 'admin' || auth()->user()->user_type == 'staff') {
                    flash("Password has been reset successfully")->success();
                    return redirect()->route('admin.dashboard');
                }
                flash("Password has been reset successfully")->success();
                return redirect()->route('home');
            } else {
                flash("Password and confirm password didn't match")->warning();
                return view('otp_systems.frontend.auth.'.get_setting('authentication_layout_select').'.reset_with_phone');
            }
        } else {
            flash("Verification code mismatch")->error();
            return view('otp_systems.frontend.auth.'.get_setting('authentication_layout_select').'.reset_with_phone');
        }
    }

  
    /**
     * @param  User $user
     * @return void
     */

    public function send_code($user){
        SmsUtility::phone_number_verification($user);
    }

    /**
     * @param  Order $order
     * @return void
     */
    public function send_order_code($order){
        $shipping = json_decode((string) $order->shipping_address);
        $phone = is_object($shipping) ? ($shipping->phone ?? null) : null;
        if($phone != null){
            SmsUtility::order_placement($phone, $order);
        }
    }

    /**
     * @param  Order $order
     * @return void
     */
    public function send_delivery_status($order){
        $shipping = json_decode((string) $order->shipping_address);
        $phone = is_object($shipping) ? ($shipping->phone ?? null) : null;
        if($phone != null){
            SmsUtility::delivery_status_change($phone, $order);
        }
    }

    /**
     * @param  Order $order
     * @return void
     */
    public function send_payment_status($order){
        $shipping = json_decode((string) $order->shipping_address);
        $phone = is_object($shipping) ? ($shipping->phone ?? null) : null;
        if($phone != null){
            SmsUtility::payment_status_change($phone, $order);
        }
    }
}
