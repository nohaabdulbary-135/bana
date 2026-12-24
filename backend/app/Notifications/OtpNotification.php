<?php

namespace App\Notifications;

use App\Notifications\Channels\InfobipSmsChannel;
use Illuminate\Notifications\Notification;

/**
 * Delivers a login code. The channel is chosen in config('bana.otp.channel'); another one (WhatsApp) is added
 * as one more class here without touching the login flow (SRS §8).
 */
class OtpNotification extends Notification
{
    public function __construct(public readonly string $code) {}

    public static function canDeliver(): bool
    {
        return match (config('bana.otp.channel')) {
            'sms' => InfobipSmsChannel::isConfigured(),
            default => false,
        };
    }

    /**
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return match (config('bana.otp.channel')) {
            'sms' => [InfobipSmsChannel::class],
            default => [],
        };
    }

    public function toSms(): string
    {
        return str_replace(':code', $this->code, config('bana.otp.sms_text'));
    }
}
