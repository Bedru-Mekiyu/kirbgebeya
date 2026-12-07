<?php

namespace App\Services\OTP;

use App\Contracts\SendSms;

class Zender implements SendSms {
    public function send($to, $from, $text, $template_id)
    {
        if (empty(config('otp.zender.service')) || config('otp.zender.service') < 2) {
            if (!empty(config('otp.zender.device'))) {
                $mode = "devices";
            } else {
                $mode = "credits";
            }

            if ($mode == "devices") {
                $params = [
                    "secret" => config('otp.zender.api_key'),
                    "mode" => "devices",
                    "device" => config('otp.zender.device'),
                    "phone" => $to,
                    "message" => $text,
                    "sim" => config('otp.zender.sim') < 2 ? 1 : 2
                ];
            } else {
                $params = [
                    "secret" => config('otp.zender.api_key'),
                    "mode" => "credits",
                    "gateway" => config('otp.zender.gateway'),
                    "phone" => $to,
                    "message" => $text
                ];
            }

            $apiurl = config('otp.zender.site_url') . "/api/send/sms";
        } else {
            $params = [
                "secret" => config('otp.zender.api_key'),
                "account" => config('otp.zender.whatsapp'),
                "type" => "text",
                "recipient" => $to,
                "message" => $text
            ];

            $apiurl = config('otp.zender.site_url') . "/api/send/whatsapp";
        }

        $args = http_build_query($params);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $apiurl);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $args);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        // Response
        $response = curl_exec($ch);
        curl_close($ch);

        return $response;
    }
}