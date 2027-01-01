<?php

namespace App\Http\Requests;

use App\Notifications\OtpNotification;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30'],
            // How the customer wants the code. Omitted (older apps) means the main way.
            'channel' => ['nullable', Rule::in(OtpNotification::CHANNELS)],
            // login = «لدي حساب»، register = «ليس لدي حساب». Omitted keeps the old behavior (create on first verify).
            'intent' => ['nullable', Rule::in(['login', 'register'])],
        ];
    }
}
