<?php

use App\Models\OtpCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'bana.otp.channel' => 'sms',
        'bana.otp.sms_provider' => 'infobip',
        'bana.otp.fixed_code' => null,
        'bana.otp.sms_countries' => ['966'],
        'services.infobip' => ['base_url' => 'abc123.api.infobip.com', 'api_key' => 'test-key', 'sender' => 'BANA'],
    ]);
});

function infobipReply(int $groupId, string $name): array
{
    return ['messages' => [['messageId' => '1', 'status' => ['groupId' => $groupId, 'name' => $name], 'destination' => '966501234567']]];
}

it('texts a random code through Infobip, and that code signs the customer in', function () {
    Http::fake(['*' => Http::response(infobipReply(1, 'PENDING_ACCEPTED'))]);

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);

    $text = '';
    Http::assertSent(function (Request $request) use (&$text): bool {
        $message = $request['messages'][0];
        $text = $message['content']['text'];

        return $request->url() === 'https://abc123.api.infobip.com/sms/3/messages'
            && $request->hasHeader('Authorization', 'App test-key')
            && $message['sender'] === 'BANA'
            && $message['destinations'] === [['to' => '966501234567']]
            && $message['options']['validityPeriod'] === ['amount' => 5, 'timeUnit' => 'MINUTES'];
    });

    // One Arabic message holds 70 characters; a longer text is billed twice.
    expect(preg_match('/\b\d{6}\b/', $text, $code))->toBe(1)->and(mb_strlen($text))->toBeLessThanOrEqual(70);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => $code[0]])->assertOk();
});

it('tells the customer when the message was not accepted, and lets them retry at once', function (Closure $reply) {
    Log::spy();
    Http::fakeSequence()->pushResponse($reply())->push(infobipReply(1, 'PENDING_ACCEPTED'));

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(502)->assertJsonPath('code', 'delivery_failed');
    expect(OtpCode::count())->toBe(0);
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), '501234567'));

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);
})->with([
    'wrong key' => [fn () => Http::response(['requestError' => []], 401)],
    'rejected' => [fn () => Http::response(infobipReply(5, 'REJECTED_NETWORK'))],
]);

it('treats an unreachable provider as a failed send', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(502);
    expect(OtpCode::count())->toBe(0);
});

it('does not text numbers outside the allowed countries', function () {
    Http::fake();

    $this->postJson('/api/v1/auth/otp', ['phone' => '+447911123456'])->assertUnprocessable()->assertJsonValidationErrors('phone');

    Http::assertNothingSent();
    expect(OtpCode::count())->toBe(0);
});

it('sends nothing while a fixed code is set', function () {
    Http::fake();
    config(['bana.otp.fixed_code' => '123456']);

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);

    Http::assertNothingSent();
});

it('refuses to send until the Infobip account is configured', function (string $key) {
    config(["services.infobip.{$key}" => null]);

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(503);
})->with(['base_url', 'api_key', 'sender']);
