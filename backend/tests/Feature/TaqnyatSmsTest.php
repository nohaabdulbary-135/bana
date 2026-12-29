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
        'bana.otp.sms_provider' => 'taqnyat',
        'bana.otp.fixed_code' => null,
        'bana.otp.sms_countries' => ['966'],
        'services.taqnyat' => ['token' => 'test-token', 'sender' => 'BanaOptical', 'template' => null, 'template_variable' => 'Var1'],
    ]);
    $this->accepted = ['statusCode' => 201, 'messageId' => 1, 'totalCount' => 1, 'accepted' => '[966501234567,]', 'rejected' => '[]'];
    $this->ask = fn () => $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567']);
});

it('texts the whole message through Taqnyat, and that code signs the customer in', function () {
    Http::fake(['*' => Http::response($this->accepted, 201)]);
    ($this->ask)()->assertStatus(202);

    $text = '';
    Http::assertSent(function (Request $request) use (&$text): bool {
        $text = $request['body'];

        return $request->url() === 'https://api.taqnyat.sa/v1/messages'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['sender'] === 'BanaOptical'
            && $request['recipients'] === ['966501234567']
            && ! isset($request['templateName']);
    });

    expect(preg_match('/\b\d{6}\b/', $text, $code))->toBe(1)->and(mb_strlen($text))->toBeLessThanOrEqual(70);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => $code[0]])->assertOk();
});

it('sends only the code when a registered template is set', function () {
    config(['services.taqnyat.template' => 'login-code']);
    Http::fake(['*' => Http::response($this->accepted, 201)]);
    ($this->ask)()->assertStatus(202);

    Http::assertSent(fn (Request $request): bool => $request['templateName'] === 'login-code'
        && preg_match('/^\d{6}$/', $request['variables']['Var1']) === 1
        && ! isset($request['body']));
});

it('tells the customer when Taqnyat refuses, logs why without the phone, and lets them retry at once', function (array $body, int $status) {
    Log::spy();
    Http::fakeSequence()->push($body, $status)->push($this->accepted, 201);

    ($this->ask)()->assertStatus(502)->assertJsonPath('code', 'delivery_failed');
    expect(OtpCode::count())->toBe(0);
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), '501234567'));

    ($this->ask)()->assertStatus(202);
})->with([
    'wrong token' => [['statusCode' => 401, 'message' => 'invalid credentials information'], 401],
    'no balance' => [['statusCode' => 2, 'message' => 'Your balance is 0'], 400],
    'refused in a successful reply' => [['statusCode' => 400, 'message' => 'Sender Name not active for 966501234567'], 200],
    'number rejected' => [['statusCode' => 201, 'accepted' => '[]', 'rejected' => '[966501234567,]'], 201],
]);

it('treats an unreachable provider as a failed send', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));

    ($this->ask)()->assertStatus(502);
    expect(OtpCode::count())->toBe(0);
});

it('refuses to send until the Taqnyat account is configured', function (string $key) {
    config(["services.taqnyat.{$key}" => null]);

    ($this->ask)()->assertStatus(503);
})->with(['token', 'sender']);
