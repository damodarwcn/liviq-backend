<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SparrowSmsService
{
    public function sendSms(string $to, string $text): bool
    {
        $driver = config('services.sparrow.driver', 'log');
        $token = config('services.sparrow.token');
        $identity = config('services.sparrow.identity', 'TheAlert');
        $endpoint = config('services.sparrow.endpoint', 'http://api.sparrowsms.com/v2/sms/');

        $cleanPhone = preg_replace('/\D+/', '', $to);
        if (str_starts_with($cleanPhone, '977') && strlen($cleanPhone) > 10) {
            $cleanPhone = substr($cleanPhone, 3);
        }

        if ($driver !== 'sparrow' || empty($token) || app()->environment('testing')) {
            Log::info("[SMS:{$driver}] To {$cleanPhone}: {$text}");

            return true;
        }

        try {
            $response = Http::timeout(10)->asForm()->post($endpoint, [
                'token' => $token,
                'from' => $identity,
                'to' => $cleanPhone,
                'text' => $text,
            ]);

            if ($response->successful()) {
                Log::info("Sparrow SMS sent to {$cleanPhone}");

                return true;
            }

            Log::warning("Sparrow SMS failed for {$cleanPhone}", [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::error("Sparrow SMS exception for {$cleanPhone}: {$e->getMessage()}");

            return false;
        }
    }

    public function sendOtp(string $to, string $otp): bool
    {
        return $this->sendSms(
            $to,
            "Your Liviq verification code is {$otp}. Valid for 30 minutes."
        );
    }
}
