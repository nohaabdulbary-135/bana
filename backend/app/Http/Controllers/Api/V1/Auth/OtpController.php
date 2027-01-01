<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\OtpDeliveryFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendOtpRequest;
use App\Http\Requests\VerifyOtpRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\OtpCode;
use App\Notifications\OtpNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Phone login with a one-time code (SRS §8). The code is never stored or logged in clear.
 */
class OtpController extends Controller
{
    /** The ways a code can reach the customer now, the main one first, so the app shows only what works. */
    public function channels(): JsonResponse
    {
        return response()->json(['data' => OtpNotification::available(filled($this->fixedCode()))]);
    }

    public function send(SendOtpRequest $request): JsonResponse
    {
        $phone = $this->phone($request->validated('phone'));
        $reviewCode = $this->reviewCode($phone);
        $fixedCode = $reviewCode ?? $this->fixedCode();
        $available = OtpNotification::available(filled($fixedCode));
        $channel = $request->validated('channel') ?? $available[0] ?? null;

        // Without a working channel or a fixed code nobody could ever receive a code, so refuse instead of pretending.
        if ($available === []) {
            return response()->json(['message' => 'خدمة رمز التحقق غير مفعّلة حاليًا.'], 503);
        }
        // Switched off while the customer's screen was open.
        if (! in_array($channel, $available, true)) {
            return response()->json(['message' => 'هذه الطريقة غير متاحة الآن، اختر طريقة أخرى.', 'code' => 'channel_unavailable'], 409);
        }

        if (blank($fixedCode) && ! Str::startsWith($phone, array_map(fn (string $code): string => '+'.$code, config('bana.otp.sms_countries')))) {
            throw ValidationException::withMessages(['phone' => 'لا يمكن إرسال رمز التحقق إلى هذا الرقم.']);
        }

        $exists = Customer::where('phone', $phone)->exists();
        $intent = $request->validated('intent');

        // The two forms in the app: a number with no account cannot "log in", and an existing one cannot "register".
        // A store reviewer may use either form, also after trying out account deletion.
        if ($reviewCode !== null) {
            $intent = null;
        }
        if ($intent === 'login' && ! $exists) {
            return response()->json(['message' => 'لا يوجد حساب بهذا الرقم، أنشئ حسابًا جديدًا.', 'code' => 'no_account'], 404);
        }
        if ($intent === 'register' && $exists) {
            return response()->json(['message' => 'لديك حساب بهذا الرقم، سجّل الدخول بدلًا من ذلك.', 'code' => 'account_exists'], 409);
        }

        if (RateLimiter::tooManyAttempts($this->lockKey($phone), 1)) {
            return $this->tooManyRequests('تم إيقاف المحاولات مؤقتًا، حاول لاحقًا.', RateLimiter::availableIn($this->lockKey($phone)));
        }

        $latest = OtpCode::latestFor($phone);

        if ($latest && $latest->created_at->addSeconds(OtpCode::RESEND_SECONDS)->isFuture()) {
            return $this->tooManyRequests('انتظر قليلًا قبل طلب رمز جديد.', (int) now()->diffInSeconds($latest->created_at->addSeconds(OtpCode::RESEND_SECONDS), false));
        }

        $code = filled($fixedCode) ? (string) $fixedCode : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $otp = OtpCode::create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(OtpCode::VALID_MINUTES),
        ]);

        // The fixed code is already known to the tester, so no paid message is sent for it.
        if (blank($fixedCode)) {
            try {
                Notification::route('otp', $phone)->notify(new OtpNotification($code, $channel));
            } catch (OtpDeliveryFailed) {
                // Nothing reached the phone: forget the code so the customer can retry at once, without the resend wait.
                $otp->delete();

                return response()->json(['message' => 'تعذّر إرسال رمز التحقق، حاول مجددًا.', 'code' => 'delivery_failed'], 502);
            }
        }

        return response()->json(['data' => ['expires_in' => OtpCode::VALID_MINUTES * 60, 'resend_in' => OtpCode::RESEND_SECONDS]], 202);
    }

    /** A fixed code in production would let anyone sign in to any number, so it is ignored there whatever the env says. */
    private function fixedCode(): ?string
    {
        return app()->isProduction() ? null : config('bana.otp.fixed_code');
    }

    /** The reusable code of the one number the app store reviewers use; null for every other number. */
    private function reviewCode(string $phone): ?string
    {
        $reviewPhone = Customer::normalizePhone((string) config('bana.otp.review_phone'));
        $code = (string) config('bana.otp.review_code');

        return $reviewPhone !== null && $reviewPhone === $phone && preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $phone = $this->phone($request->validated('phone'));

        $lockKey = $this->lockKey($phone);

        if (RateLimiter::tooManyAttempts($lockKey, 1)) {
            return $this->tooManyRequests('تم إيقاف المحاولات مؤقتًا، حاول لاحقًا.', RateLimiter::availableIn($lockKey));
        }

        $result = DB::transaction(function () use ($phone, $request, $lockKey): array {
            $otp = OtpCode::query()->where('phone', $phone)->usable()->latest('id')->lockForUpdate()->first();

            if ($otp === null || ! Hash::check($request->validated('code'), $otp->code_hash)) {
                // Wrong tries are counted per phone, not per code, so asking for a new code does not reset them.
                $failKey = 'otp-fail:'.$phone;
                RateLimiter::hit($failKey, OtpCode::LOCK_MINUTES * 60);

                if (RateLimiter::attempts($failKey) >= OtpCode::MAX_ATTEMPTS) {
                    RateLimiter::clear($failKey);
                    RateLimiter::hit($lockKey, OtpCode::LOCK_MINUTES * 60);

                    return ['status' => 'locked', 'retry_after' => OtpCode::LOCK_MINUTES * 60];
                }

                return ['status' => 'invalid'];
            }

            RateLimiter::clear('otp-fail:'.$phone);
            $otp->update(['consumed_at' => now()]);

            $customer = Customer::firstOrCreate(['phone' => $phone], ['phone_verified_at' => now(), 'name' => $request->validated('name')]);
            $customer->forceFill(['phone_verified_at' => $customer->phone_verified_at ?? now()])->save();

            return ['status' => 'ok', 'customer' => $customer];
        });

        if ($result['status'] === 'locked') {
            return $this->tooManyRequests('تم إيقاف المحاولات مؤقتًا، حاول لاحقًا.', $result['retry_after']);
        }

        if ($result['status'] === 'invalid') {
            throw ValidationException::withMessages(['code' => 'الرمز غير صحيح أو منتهي الصلاحية.']);
        }

        return response()->json(['data' => [
            // Long-lived on purpose (SRS §8); the customer can sign out of every device.
            'token' => $result['customer']->createToken('app')->plainTextToken,
            'customer' => (new CustomerResource($result['customer']))->resolve($request),
        ]]);
    }

    private function phone(string $input): string
    {
        return Customer::normalizePhone($input)
            ?? throw ValidationException::withMessages(['phone' => 'رقم الجوال غير صحيح.']);
    }

    /**
     * Set for LOCK_MINUTES after MAX_ATTEMPTS wrong codes; blocks both sending and verifying for the phone.
     */
    private function lockKey(string $phone): string
    {
        return 'otp-lock:'.$phone;
    }

    private function tooManyRequests(string $message, int $retryAfter): JsonResponse
    {
        return response()->json(['message' => $message, 'retry_after' => max($retryAfter, 1)], 429)->header('Retry-After', (string) max($retryAfter, 1));
    }
}
