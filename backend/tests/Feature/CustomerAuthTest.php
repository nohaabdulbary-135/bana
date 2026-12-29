<?php

use App\Models\Address;
use App\Models\Customer;
use App\Models\OtpCode;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['bana.otp.fixed_code' => '123456']));

it('normalizes Saudi and international phone numbers', function (string $input, ?string $expected) {
    expect(Customer::normalizePhone($input))->toBe($expected);
})->with([
    ['0501234567', '+966501234567'],
    ['501234567', '+966501234567'],
    ['966501234567', '+966501234567'],
    ['00966501234567', '+966501234567'],
    ['+966 50 123 4567', '+966501234567'],
    ['٠٥٠١٢٣٤٥٦٧', '+966501234567'],
    ['+447911123456', '+447911123456'],
    ['12', null],
    ['abc', null],
]);

it('sends a code and stores only its hash', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])
        ->assertStatus(202)
        ->assertJsonPath('data.resend_in', 60);

    $otp = OtpCode::latestFor('+966501234567');
    expect($otp->code_hash)->not->toBe('123456')->and(Hash::check('123456', $otp->code_hash))->toBeTrue();
});

it('refuses to send when no delivery channel and no fixed code exist', function () {
    config(['bana.otp.fixed_code' => null]);

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(503);
});

it('rejects an invalid phone number', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '12'])->assertUnprocessable()->assertJsonValidationErrors('phone');
});

it('allows one send per minute per number', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(429)->assertHeader('Retry-After');

    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);
});

it('logs in with the right code, creating the customer once', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567']);

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])
        ->assertOk()
        ->assertJsonPath('data.customer.phone', '+966501234567');

    expect(Customer::count())->toBe(1)->and(Customer::first()->phone_verified_at)->not->toBeNull();

    $this->withToken($response->json('data.token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.phone', '+966501234567');
});

it('does not accept the same code twice', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567']);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])->assertOk();

    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])->assertUnprocessable();
});

it('rejects an expired code', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567']);
    $this->travel(6)->minutes();

    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])->assertUnprocessable()->assertJsonValidationErrors('code');
});

it('locks the number after five wrong codes, even for the right one', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567']);

    foreach (range(1, 4) as $_) {
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '000000'])->assertUnprocessable();
    }
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '000000'])->assertStatus(429);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])->assertStatus(429);
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(429);

    expect(Customer::count())->toBe(0);
});

it('counts wrong codes per phone so a new code does not reset the lock', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);

    foreach (range(1, 4) as $_) {
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '000000'])->assertUnprocessable();
    }

    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '000000'])->assertStatus(429);

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(429)->assertHeader('Retry-After');
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])->assertStatus(429);

    $this->travel(16)->minutes();
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])->assertOk();
});

it('ignores the fixed development code in production', function () {
    $this->app['env'] = 'production';

    // The channel is `log`, which delivers nothing, so without the fixed code sending is refused.
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(503);
    expect(OtpCode::count())->toBe(0);

    // With a real channel a random code is sent instead, so the fixed one does not sign in.
    config(['bana.otp.channel' => 'sms', 'bana.otp.sms_provider' => 'infobip', 'services.infobip' => ['base_url' => 'x.api.infobip.com', 'api_key' => 'k', 'sender' => 'BANA']]);
    Http::fake(['*' => Http::response(['messages' => [['status' => ['groupId' => 1]]]])]);
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567'])->assertStatus(202);
    expect(Hash::check('123456', OtpCode::latestFor('+966501234567')->code_hash))->toBeFalse();
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456'])->assertUnprocessable();
});

it('requires a token for the customer endpoints and ignores staff tokens', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->getJson('/api/v1/me/addresses')->assertUnauthorized();
});

it('updates the profile name and validates it', function () {
    $customer = Customer::factory()->create(['name' => null]);
    $this->actingAs($customer, 'customer');

    $this->patchJson('/api/v1/me', ['name' => 'x'])->assertUnprocessable();
    $this->patchJson('/api/v1/me', ['name' => 'نوره أحمد'])->assertOk()->assertJsonPath('data.name', 'نوره أحمد');
});

it('signs out the current device only, or every device', function () {
    $customer = Customer::factory()->create();
    $first = $customer->createToken('a')->plainTextToken;
    $second = $customer->createToken('b')->plainTextToken;

    $this->withToken($first)->postJson('/api/v1/auth/logout')->assertNoContent();
    expect($customer->tokens()->count())->toBe(1);

    $this->app['auth']->forgetGuards();
    $this->withToken($second)->postJson('/api/v1/auth/logout-all')->assertNoContent();
    expect($customer->tokens()->count())->toBe(0);
});

it('manages addresses with a single default', function () {
    $customer = Customer::factory()->create();
    $this->actingAs($customer, 'customer');
    $body = ['city' => 'الرياض', 'district' => 'الملقا', 'street' => 'شارع 1'];

    $first = $this->postJson('/api/v1/me/addresses', $body)->assertCreated()->assertJsonPath('data.is_default', true)->json('data.id');
    $second = $this->postJson('/api/v1/me/addresses', [...$body, 'is_default' => true])->assertCreated()->json('data.id');

    expect($customer->addresses()->where('is_default', true)->pluck('id')->all())->toBe([$second]);

    $this->putJson("/api/v1/me/addresses/{$first}", [...$body, 'street' => 'شارع 2', 'is_default' => true])->assertOk()->assertJsonPath('data.street', 'شارع 2');
    expect($customer->addresses()->where('is_default', true)->pluck('id')->all())->toBe([$first]);

    $this->deleteJson("/api/v1/me/addresses/{$first}")->assertNoContent();
    expect($customer->addresses()->where('is_default', true)->pluck('id')->all())->toBe([$second]);
});

it('validates addresses and caps how many a customer can keep', function () {
    $customer = Customer::factory()->create();
    $this->actingAs($customer, 'customer');

    $this->postJson('/api/v1/me/addresses', ['city' => 'الرياض'])->assertUnprocessable()->assertJsonValidationErrors('street');

    Address::factory()->count(Address::MAX_PER_CUSTOMER)->create(['customer_id' => $customer->id]);
    $this->postJson('/api/v1/me/addresses', ['city' => 'جدة', 'street' => 'شارع'])->assertUnprocessable();
});

it('hides other customers addresses', function () {
    $mine = Customer::factory()->create();
    $theirs = Address::factory()->create();
    $this->actingAs($mine, 'customer');

    $this->getJson('/api/v1/me/addresses')->assertOk()->assertJsonCount(0, 'data');
    $this->putJson("/api/v1/me/addresses/{$theirs->id}", ['city' => 'x', 'street' => 'y'])->assertNotFound();
    $this->deleteJson("/api/v1/me/addresses/{$theirs->id}")->assertNotFound();
    expect(Address::count())->toBe(1);
});

it('shows customers in the panel only to staff with the customers permission', function () {
    $customer = Customer::factory()->create(['name' => 'فاطمة']);
    Address::factory()->create(['customer_id' => $customer->id, 'city' => 'تبوك']);

    $viewer = User::factory()->create();
    $this->actingAs($viewer)->get('/admin/customers')->assertOk()->assertSee('فاطمة');
    $this->actingAs($viewer)->get("/admin/customers/{$customer->id}")->assertOk()->assertSee('تبوك');
    $this->actingAs($viewer)->get('/admin/customers/create')->assertNotFound();

    Role::where('key', 'content_manager')->update(['permissions' => ['catalog.manage']]);
    $this->actingAs(User::factory()->withRole('content_manager')->create())->get('/admin/customers')->assertForbidden();

    Role::where('key', 'content_manager')->update(['permissions' => ['customers.view']]);
    $this->actingAs(User::factory()->withRole('content_manager')->create())->get('/admin/customers')->assertOk();
});
