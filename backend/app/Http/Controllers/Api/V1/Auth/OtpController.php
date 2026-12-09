<?php

namespace App\Http\Controllers\Api\V1\Auth;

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
use Illuminate\Validation\ValidationException;

/**
 * Phone login with a one-time code (SRS §8). The code is never stored or logged in clear.
 */
class OtpController extends Controller
{
    public function send(SendOtpRequest $request): JsonResponse
    {
        $phone = $this->phone($request->validated('phone'));
        $fixedCode = config('bana.otp.fixed_code');

        // `log` delivers nothing: without a fixed code nobody could ever receive a code, so refuse instead of pretending.
        if (blank($fixedCode) && config('bana.otp.channel') === 'log') {
            return response()->json(['message' => 'خدمة رمز التحقق غير مفعّلة حاليًا.'], 503);
        }

        $exists = Customer::where('phone', $phone)->exists();
        $intent = $request->validated('intent');

        // The two forms in the app: a number with no account cannot "log in", and an existing one cannot "register".
        if ($intent === 'login' && ! $exists) {
            return response()->json(['message' => 'لا يوجد حساب بهذا الرقم، أنشئ حسابًا جديدًا.', 'code' => 'no_account'], 404);
        }
        if ($intent === 'register' && $exists) {
            return response()->json(['message' => 'لديك حساب بهذا الرقم، سجّل الدخول بدلًا من ذلك.', 'code' => 'account_exists'], 409);
        }

        $latest = OtpCode::latestFor($phone);

        if ($latest?->isLocked()) {
            return $this->tooManyRequests('تم إيقاف المحاولات مؤقتًا، حاول لاحقًا.', (int) now()->diffInSeconds($latest->locked_until, false));
        }

        if ($latest && $latest->created_at->addSeconds(OtpCode::RESEND_SECONDS)->isFuture()) {
            return $this->tooManyRequests('انتظر قليلًا قبل طلب رمز جديد.', (int) now()->diffInSeconds($latest->created_at->addSeconds(OtpCode::RESEND_SECONDS), false));
        }

        $code = filled($fixedCode) ? (string) $fixedCode : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        OtpCode::create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(OtpCode::VALID_MINUTES),
        ]);

        Notification::route('otp', $phone)->notify(new OtpNotification($code));

        return response()->json(['data' => ['expires_in' => OtpCode::VALID_MINUTES * 60, 'resend_in' => OtpCode::RESEND_SECONDS]], 202);
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $phone = $this->phone($request->validated('phone'));

        $result = DB::transaction(function () use ($phone, $request): array {
            $otp = OtpCode::query()->where('phone', $phone)->usable()->latest('id')->lockForUpdate()->first();

            if ($otp === null) {
                return ['status' => 'invalid'];
            }

            if ($otp->isLocked()) {
                return ['status' => 'locked', 'retry_after' => (int) now()->diffInSeconds($otp->locked_until, false)];
            }

            if (! Hash::check($request->validated('code'), $otp->code_hash)) {
                $otp->attempts++;

                if ($otp->attempts >= OtpCode::MAX_ATTEMPTS) {
                    $otp->locked_until = now()->addMinutes(OtpCode::LOCK_MINUTES);
                }

                $otp->save();

                return $otp->isLocked()
                    ? ['status' => 'locked', 'retry_after' => OtpCode::LOCK_MINUTES * 60]
                    : ['status' => 'invalid'];
            }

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

    private function tooManyRequests(string $message, int $retryAfter): JsonResponse
    {
        return response()->json(['message' => $message, 'retry_after' => max($retryAfter, 1)], 429)->header('Retry-After', (string) max($retryAfter, 1));
    }
}
