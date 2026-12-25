<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * No SMS provider yet: the message is written to the log
 * (storage/logs/laravel.log), so codes can be read while testing.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message): void
    {
        Log::info('[SMS] to '.$to.': '.$message);
    }
}
