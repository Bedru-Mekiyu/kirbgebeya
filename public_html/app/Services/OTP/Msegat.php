<?php

namespace App\Services\OTP;

use App\Contracts\SendSms;

class Msegat implements SendSms {
    public function send($to, $from, $text, $template_id)
    {
        $url = "https://www.msegat.com/gw/sendsms.php";
        $data = [
            "apiKey" => config('otp.msegat.api_key'),
            "numbers" => $to,
            "userName" => config('otp.msegat.username'),
            "userSender" => config('otp.msegat.user_sender'),
            "msg" => $text
        ];
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $response = curl_exec($ch);
        curl_close($ch);
        return $response;
    }
}