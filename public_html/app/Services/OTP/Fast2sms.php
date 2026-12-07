<?php

namespace App\Services\OTP;

use App\Contracts\SendSms;

class Fast2sms implements SendSms {
    
    public function send($to, $from, $text, $template_id)
    {
        if (strpos($to, '+91') !== false) {
            $to = substr($to, 3);
        }

        if (config('otp.fast2sms.route') == 'dlt_manual') {
            $fields = array(
                "sender_id" => config('otp.fast2sms.sender_id'),
                "message" => $text,
                "template_id" => $template_id,
                "entity_id" => config('otp.fast2sms.entity_id'),
                "language" => config('otp.fast2sms.language'),
                "route" => config('otp.fast2sms.route'),
                "numbers" => $to,
            );
        } else {
            $fields = array(
                "sender_id" => config('otp.fast2sms.sender_id'),
                "message" => $text,
                "language" => config('otp.fast2sms.language'),
                "route" => config('otp.fast2sms.route'),
                "numbers" => $to,
            );
        }


        $auth_key = config('otp.fast2sms.auth_key');

        $curl = curl_init();

        curl_setopt_array($curl, array(
            CURLOPT_URL => "https://www.fast2sms.com/dev/bulkV2",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => "",
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => "POST",
            CURLOPT_POSTFIELDS => json_encode($fields),
            CURLOPT_HTTPHEADER => array(
                "authorization: $auth_key",
                "accept: */*",
                "cache-control: no-cache",
                "content-type: application/json"
            ),
        ));

        $response = curl_exec($curl);
        $err = curl_error($curl);

        curl_close($curl);

        return $response;
    }
}