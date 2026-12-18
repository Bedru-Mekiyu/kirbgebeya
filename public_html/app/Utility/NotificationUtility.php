<?php

namespace App\Utility;

use App\Jobs\SendFirebaseNotificationJob;
use App\Jobs\SendOrderSmsJob;
use App\Mail\InvoiceEmailManager;
use App\Models\User;
use App\Models\SmsTemplate;
use Mail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use App\Notifications\OrderNotification;

class NotificationUtility
{
    public static function sendOrderPlacedNotification($order, $request = null)
    {       
        //sends email to customer with the invoice pdf attached
        $array['view'] = 'emails.invoice';
        $array['subject'] = translate('A new order has been placed') . ' - ' . $order->code;
        $array['from'] = config('mail.from.address');
        $array['order'] = $order;
        try {
            if ($order->user && $order->user->email != null) {
                Mail::to($order->user->email)->queue(new InvoiceEmailManager($array));
            }
            if ($order->orderDetails->first() && $order->orderDetails->first()->product && $order->orderDetails->first()->product->user) {
                Mail::to($order->orderDetails->first()->product->user->email)->queue(new InvoiceEmailManager($array));
            }
        } catch (\Throwable $e) {

        }

        $orderPlacementSmsActive = addon_is_activated('otp_system') && Cache::remember('sms_template_order_placement_active', 300, function () {
            try {
                $template = SmsTemplate::where('identifier', 'order_placement')->first();
                return $template && (int) $template->status === 1;
            } catch (\Throwable $e) {
                return false;
            }
        });

        if ($orderPlacementSmsActive) {
            try {
                SendOrderSmsJob::dispatch((int) $order->id);
            } catch (\Throwable $e) {

            }
        }

        //sends Notifications to user
        self::sendNotification($order, 'placed');
        if ($request != null && get_setting('google_firebase') == 1 && $order->user && $order->user->device_token != null) {
            $request->device_token = $order->user->device_token;
            $request->title = "Order placed !";
            $request->text = "An order {$order->code} has been placed";

            $request->type = "order";
            $request->id = $order->id;
            $request->user_id = $order->user->id;

            self::sendFirebaseNotification($request);
        }
    }

    public static function sendNotification($order, $order_status)
    {
        $admin = get_admin();
        $adminId = $admin ? $admin->id : null;
        $userIds = array_values(array_unique(array_filter([
            $order->user_id,
            $order->seller_id,
            $adminId,
        ])));
        $users = empty($userIds) ? collect() : User::findMany($userIds);

        $order_notification = array();
        $order_notification['order_id'] = $order->id;
        $order_notification['order_code'] = $order->code;
        $order_notification['user_id'] = $order->user_id;
        $order_notification['seller_id'] = $order->seller_id;
        $order_notification['status'] = $order_status;

        Notification::send($users, new OrderNotification($order_notification));
    }

    /** Tells the admin that a cancelled order was paid. It must never undo the payment or the cancellation. */
    public static function sendRefundNeeded($order): void
    {
        try {
            $admin = get_admin();
            if ($admin) {
                Notification::send($admin, new OrderNotification([
                    'order_id' => $order->id,
                    'order_code' => $order->code,
                    'user_id' => $order->user_id,
                    'seller_id' => $order->seller_id,
                    'status' => 'cancelled_but_paid,_please_refund',
                ]));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function sendFirebaseNotification($req)
    {
        $payload = [
            'device_token' => (string) data_get($req, 'device_token', ''),
            'title'        => (string) data_get($req, 'title', ''),
            'text'         => (string) data_get($req, 'text', ''),
            'type'         => (string) data_get($req, 'type', ''),
            'id'           => data_get($req, 'id'),
            'user_id'      => data_get($req, 'user_id'),
        ];

        if ($payload['device_token'] === '') {
            return;
        }

        SendFirebaseNotificationJob::dispatch($payload);
    }
}
