<?php

namespace App\Notifications;

use App\Models\Setting;
use App\Notifications\Channels\InfobipSmsChannel;
use App\Notifications\Channels\TaqnyatSmsChannel;
use App\Notifications\Channels\WhatsAppCodeChannel;
use Illuminate\Notifications\Notification;

/**
 * Delivers a login code by SMS, or on WhatsApp when the customer asks for it (SRS §8).
 */
class OtpNotification extends Notification
{
    public const CHANNELS = ['sms', 'whatsapp'];

    public function __construct(public readonly string $code, public readonly string $channel = 'sms') {}

    /**
     * The ways a customer may receive a code now, the main one first. SMS is set up on the server; WhatsApp also
     * needs staff to switch it on in the dashboard.
     *
     * @param  bool  $fixedCode  Development and staging: nothing is sent, so an account that is not linked yet can still be tried.
     * @return list<string>
     */
    public static function available(bool $fixedCode = false): array
    {
        return array_values(array_filter([
            $fixedCode || (config('bana.otp.channel') === 'sms' && self::smsChannel()::isConfigured()) ? 'sms' : null,
            Setting::whatsAppLoginCodes() && ($fixedCode || WhatsAppCodeChannel::isConfigured()) ? 'whatsapp' : null,
        ]));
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
        return [$this->channel === 'whatsapp' ? WhatsAppCodeChannel::class : self::smsChannel()];
    }

    public function toSms(): string
    {
        return str_replace(':code', $this->code, config('bana.otp.sms_text'));
    }
}
