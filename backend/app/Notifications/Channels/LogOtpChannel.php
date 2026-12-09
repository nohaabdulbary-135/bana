<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Development channel: nothing is sent. The code is never written to the log (SRS §8); use the fixed code instead.
 */
class LogOtpChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        Log::info('OTP issued (not delivered: log channel).', ['phone_suffix' => substr($notifiable->routeNotificationFor('otp'), -3)]);
    }
}
