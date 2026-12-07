<?php

namespace App\Services\OTP;

use App\Contracts\SendSms;
use Twilio\Rest\Client;

class Twillo implements SendSms
{

    public function send($to, $from, $text, $template_id)
    {
        $sid = config('otp.twilio.sid'); // Your Account SID from www.twilio.com/console
        $token = config('otp.twilio.auth_token'); // Your Auth Token from www.twilio.com/console
        $type = config('otp.twilio.type'); // sms type

        $client = new Client($sid, $token);
        try {
            $client->messages->create(
                ($type == 1) ? $to : "whatsapp:" . $to, // Text this number
                array(
                    'from' =>  ($type == 1) ? config('otp.twilio.valid_number') : "whatsapp:" . config('otp.twilio.valid_number'), // From a valid Twilio number
                    'body' => $text
                )
            );
        } catch (\Exception $e) {
        }
    }
}
