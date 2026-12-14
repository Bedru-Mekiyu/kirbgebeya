<?php

namespace App\Utility;

use App\Models\OtpConfiguration;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Services\SendSmsService;

class SmsUtility
{
    public static function phone_number_verification($user = '')
    {
        $sms_template   = SmsTemplate::where('identifier', 'phone_number_verification')->first();
        if (!$sms_template) {
            return;
        }
        $sms_body       = $sms_template->sms_body;
        $sms_body       = str_replace('[[code]]', $user->verification_code, $sms_body);
        $sms_body       = str_replace('[[site_name]]', config('app.name'), $sms_body);
        $template_id    = $sms_template->template_id;
        
        (new SendSmsService())->sendSMS($user->phone, config('app.name'), $sms_body, $template_id);
    }

    public static function password_reset($user = '')
    {
        $sms_template   = SmsTemplate::where('identifier', 'password_reset')->first();
        if (!$sms_template) {
            return;
        }
        $sms_body       = $sms_template->sms_body;
        $sms_body       = str_replace('[[code]]', $user->verification_code, $sms_body);
        $template_id    = $sms_template->template_id;
        
        (new SendSmsService())->sendSMS($user->phone, config('app.name'), $sms_body, $template_id);
    }

    public static function order_placement($phone = '', $order = '')
    {
        $sms_template   = SmsTemplate::where('identifier', 'order_placement')->first();
        if (!$sms_template) {
            return;
        }
        $sms_body       = $sms_template->sms_body;
        $sms_body       = str_replace('[[order_code]]', $order->code, $sms_body);
        $template_id    = $sms_template->template_id;
        
        (new SendSmsService())->sendSMS($phone, config('app.name'), $sms_body, $template_id);
    }

    public static function delivery_status_change($phone = '', $order = null)
    {
        $sms_template   = SmsTemplate::where('identifier', 'delivery_status_change')->first();
        if (!$sms_template) {
            return;
        }
        if (!$order || !$sms_template) {
            return;
        }
        $sms_body       = $sms_template->sms_body;
        $delivery_status = translate(ucfirst(str_replace('_', ' ', $order->delivery_status)));

        $sms_body       = str_replace('[[delivery_status]]', $delivery_status, $sms_body);
        $sms_body       = str_replace('[[order_code]]', $order->code, $sms_body);
        $template_id    = $sms_template->template_id;

        (new SendSmsService())->sendSMS($phone, config('app.name'), $sms_body, $template_id);
        
    }

    public static function payment_status_change($phone = '', $order = '')
    {
        $sms_template   = SmsTemplate::where('identifier', 'payment_status_change')->first();
        if (!$sms_template) {
            return;
        }
        $sms_body       = $sms_template->sms_body;
        $sms_body       = str_replace('[[payment_status]]', translate(ucfirst($order->payment_status)), $sms_body);
        $sms_body       = str_replace('[[order_code]]', $order->code, $sms_body);
        $template_id    = $sms_template->template_id;
        
        (new SendSmsService())->sendSMS($phone, config('app.name'), $sms_body, $template_id);
    }

    public static function assign_delivery_boy($phone = '', $code = '')
    {
        $sms_template   = SmsTemplate::where('identifier', 'assign_delivery_boy')->first();
        if (!$sms_template) {
            return;
        }
        $sms_body       = $sms_template->sms_body;
        $sms_body       = str_replace('[[order_code]]', $code, $sms_body);
        $template_id    = $sms_template->template_id;
        
        (new SendSmsService())->sendSMS($phone, config('app.name'), $sms_body, $template_id);
        
    }
}
