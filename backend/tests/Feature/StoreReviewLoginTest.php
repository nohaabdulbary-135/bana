<?php

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    app()->detectEnvironment(fn () => 'production');
    config([
        'bana.otp.channel' => 'sms',
        'bana.otp.sms_provider' => 'taqnyat',
        'bana.otp.fixed_code' => '123456',
        'services.taqnyat' => ['token' => 't', 'sender' => 'Bana', 'template' => null, 'template_variable' => 'Var1'],
        'bana.otp.review_phone' => '0500000001',
        'bana.otp.review_code' => '481920',
    ]);
});

afterEach(fn () => app()->detectEnvironment(fn () => 'testing'));

it('lets a store reviewer sign in to the production app again and again without an SMS', function (string $intent) {
    Http::fake();
    foreach ([1, 2] as $try) {
        $this->postJson('/api/v1/auth/otp', ['phone' => '0500000001', 'intent' => $intent])->assertStatus(202);
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0500000001', 'code' => '481920'])->assertOk()->assertJsonPath('data.customer.phone', '+966500000001');
        $this->travel(2)->minutes();
    }
    Http::assertNothingSent();
})->with(['login', 'register']);

it('gives every other number a real code only', function () {
    Http::fake(['api.taqnyat.sa/*' => Http::response(['statusCode' => 201, 'rejected' => '[]'], 201)]);
    Customer::factory()->create(['phone' => '+966501234567']);

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567', 'intent' => 'login'])->assertStatus(202);

    Http::assertSentCount(1);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '481920'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])->assertUnprocessable();
});

it('stays off unless both the number and a 6-digit code are set', function (?string $phone, ?string $code) {
    Http::fake(['api.taqnyat.sa/*' => Http::response(['statusCode' => 201, 'rejected' => '[]'], 201)]);
    config(['bana.otp.review_phone' => $phone, 'bana.otp.review_code' => $code]);

    $this->postJson('/api/v1/auth/otp', ['phone' => '0500000001'])->assertStatus(202);

    Http::assertSentCount(1);
})->with([[null, '481920'], ['', '481920'], ['0500000001', null], ['0500000001', '1234']]);
