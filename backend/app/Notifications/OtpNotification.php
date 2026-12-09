<?php

namespace App\Notifications;

use App\Notifications\Channels\LogOtpChannel;
use Illuminate\Notifications\Notification;

/**
 * Delivers a login code. The channel is chosen in config('bana.otp.channel'); a WhatsApp or SMS channel is
 * added as one more class here without touching the login flow (SRS §8).
 */
class OtpNotification extends Notification
{
    public function __construct(public readonly string $code) {}

    /**
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return match (config('bana.otp.channel')) {
            default => [LogOtpChannel::class],
        };
    }
}
