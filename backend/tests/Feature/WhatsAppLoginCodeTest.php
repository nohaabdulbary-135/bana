<?php

use App\Filament\Pages\GeneralSettings;
use App\Models\OtpCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'bana.otp.channel' => 'sms',
        'bana.otp.sms_provider' => 'taqnyat',
        'bana.otp.fixed_code' => null,
        'bana.otp.sms_countries' => ['966'],
        'services.taqnyat' => ['token' => 't', 'sender' => 'BanaOptical', 'template' => null, 'template_variable' => 'Var1'],
        'services.whatsapp.token' => 'wa-token',
        'services.whatsapp.phone_number_id' => '1055',
        'services.whatsapp.version' => 'v23.0',
        'services.whatsapp.language' => 'ar',
    ]);
    Setting::put(Setting::WHATSAPP_LOGIN_CODES, true);
    $this->ask = fn (?string $channel) => $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567', 'channel' => $channel]);
    $this->channels = fn () => $this->getJson('/api/v1/auth/otp/channels')->assertOk()->json('data');
});

it('sends the code on WhatsApp when the customer picks it, and that code signs them in', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    ($this->ask)('whatsapp')->assertStatus(202);

    $code = '';
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use (&$code): bool {
        [$body, $button] = $request['template']['components'];
        $code = $body['parameters'][0]['text'];

        return $request->url() === 'https://graph.facebook.com/v23.0/1055/messages'
            && $request->hasHeader('Authorization', 'Bearer wa-token')
            && $request['to'] === '966501234567'
            && $request['template']['name'] === 'bana_login_code'
            && $button['sub_type'] === 'url' && $button['parameters'][0]['text'] === $code;
    });

    expect($code)->toMatch('/^\d{6}$/');
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => $code])->assertOk();
});

it('sends an SMS only, when the customer picks it or an older app does not say', function (?string $channel) {
    Http::fake(['api.taqnyat.sa/*' => Http::response(['statusCode' => 201, 'rejected' => '[]'], 201)]);

    ($this->ask)($channel)->assertStatus(202);

    Http::assertSentCount(1);
})->with(['sms', null]);

it('offers WhatsApp only when staff switched it on and the account is linked', function () {
    expect(($this->channels)())->toBe(['sms', 'whatsapp']);

    config(['services.whatsapp.token' => null]);
    expect(($this->channels)())->toBe(['sms']);

    config(['services.whatsapp.token' => 'wa-token']);
    Setting::put(Setting::WHATSAPP_LOGIN_CODES, false);
    expect(($this->channels)())->toBe(['sms']);
    ($this->ask)('whatsapp')->assertStatus(409)->assertJsonPath('code', 'channel_unavailable');
    expect(OtpCode::count())->toBe(0);
});

it('uses WhatsApp as the main way when SMS is not set up', function () {
    config(['services.taqnyat.token' => null]);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

    expect(($this->channels)())->toBe(['whatsapp']);
    ($this->ask)(null)->assertStatus(202);
});

it('can be tried with the fixed code before the account is linked, sending nothing', function () {
    config(['bana.otp.fixed_code' => '123456', 'services.whatsapp.token' => null, 'services.taqnyat.token' => null]);
    Http::fake();

    expect(($this->channels)())->toBe(['sms', 'whatsapp']);
    ($this->ask)('whatsapp')->assertStatus(202);
    Http::assertNothingSent();

    $this->app['env'] = 'production';
    expect(($this->channels)())->toBe([]);
});

it('tells the customer when WhatsApp refuses, logs no phone, and lets them switch to SMS at once', function (Closure $reply) {
    Log::spy();
    Http::fake(['graph.facebook.com/*' => $reply(), 'api.taqnyat.sa/*' => Http::response(['statusCode' => 201, 'rejected' => '[]'], 201)]);

    ($this->ask)('whatsapp')->assertStatus(502)->assertJsonPath('code', 'delivery_failed');
    expect(OtpCode::count())->toBe(0);
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), '501234567'));

    ($this->ask)('sms')->assertStatus(202);
})->with([
    'refused' => [fn () => Http::response(['error' => ['code' => 131026, 'message' => 'undeliverable to 966501234567']], 400)],
    'unreachable' => [fn () => fn () => throw new ConnectionException('timed out')],
]);

it('is switched from the dashboard', function () {
    Livewire::actingAs(User::factory()->create(), 'web')->test(GeneralSettings::class)
        ->assertFormSet(['whatsapp_login_codes' => true])
        ->fillForm(['whatsapp_login_codes' => false])->call('save')->assertHasNoFormErrors();

    expect(Setting::whatsAppLoginCodes())->toBeFalse();
});
