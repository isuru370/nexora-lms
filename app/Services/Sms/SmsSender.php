<?php

namespace App\Services\Sms;

/**
 * Sends one SMS. The provider is chosen in config/nexora.php (sms.driver).
 */
interface SmsSender
{
    /**
     * @param  string  $to  E.164, e.g. +94771234567
     */
    public function send(string $to, string $message): void;
}
