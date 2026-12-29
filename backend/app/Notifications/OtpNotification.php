<?php

namespace App\Notifications;

use App\Notifications\Channels\InfobipSmsChannel;
use App\Notifications\Channels\TaqnyatSmsChannel;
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
            'sms' => self::smsChannel()::isConfigured(),
            default => false,
        };
    }

    /**
     * @return class-string<InfobipSmsChannel|TaqnyatSmsChannel>
     */
    private static function smsChannel(): string
    {
        return match (config('bana.otp.sms_provider')) {
            'taqnyat' => TaqnyatSmsChannel::class,
            'infobip' => InfobipSmsChannel::class,
        };
    }

    /**
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return match (config('bana.otp.channel')) {
            'sms' => [self::smsChannel()],
            default => [],
        };
    }

    public function toSms(): string
    {
        return str_replace(':code', $this->code, config('bana.otp.sms_text'));
    }
}
