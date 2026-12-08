<?php

namespace App\Jobs;

use App\Models\FirebaseNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendFirebaseNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public array $payload;
    public int $tries = 3;
    public int $timeout = 15;

    /**
     * Create a new job instance.
     */
    public function __construct(array $payload)
    {
        $this->payload = $payload;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $deviceToken = (string) ($this->payload['device_token'] ?? '');
        if ($deviceToken === '') {
            return;
        }

        $serverKey = (string) config('services.fcm.server_key', '');
        if ($serverKey !== '') {
            $fields = [
                'to' => $deviceToken,
                'notification' => [
                    'body' => (string) ($this->payload['text'] ?? ''),
                    'title' => (string) ($this->payload['title'] ?? ''),
                    'sound' => 'default',
                ],
                'data' => [
                    'item_type' => (string) ($this->payload['type'] ?? ''),
                    'item_type_id' => $this->payload['id'] ?? null,
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                ],
            ];

            $headers = [
                'Authorization: key=' . $serverKey,
                'Content-Type: application/json',
            ];

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, 'https://fcm.googleapis.com/fcm/send');
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
            curl_exec($ch);
            curl_close($ch);
        }

        $firebaseNotification = new FirebaseNotification();
        $firebaseNotification->title = (string) ($this->payload['title'] ?? '');
        $firebaseNotification->text = (string) ($this->payload['text'] ?? '');
        $firebaseNotification->item_type = (string) ($this->payload['type'] ?? '');
        $firebaseNotification->item_type_id = $this->payload['id'] ?? null;
        $firebaseNotification->receiver_id = $this->payload['user_id'] ?? null;
        $firebaseNotification->save();
    }
}
