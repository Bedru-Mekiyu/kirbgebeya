<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class Recaptcha implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $secret = (string) config('services.recaptcha.secret', '');
        if ($secret === '' || empty($value)) {
            return false;
        }

        $data = [
            'secret' => $secret,
            'response' => $value,
        ];

        try {
            $verify = curl_init();
            curl_setopt(
                $verify,
                CURLOPT_URL,
                'https://www.google.com/recaptcha/api/siteverify'
            );
            curl_setopt($verify, CURLOPT_POST, true);
            curl_setopt(
                $verify,
                CURLOPT_POSTFIELDS,
                http_build_query($data)
            );
            curl_setopt($verify, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($verify, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($verify, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($verify, CURLOPT_TIMEOUT, 10);
            curl_setopt($verify, CURLOPT_RETURNTRANSFER, true);
            $response = curl_exec($verify);
            curl_close($verify);

            if ($response === false) {
                return false;
            }
            $decoded = json_decode($response);

            return is_object($decoded) && !empty($decoded->success);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'reCAPTCHA verification failed.';
    }
}
